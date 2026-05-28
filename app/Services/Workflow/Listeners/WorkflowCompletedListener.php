<?php

namespace App\Services\Workflow\Listeners;

use App\Exceptions\RunException;
use App\Models\UserTransaction;
use App\Services\UserActions;
use App\Services\Workflow\Events\WorkflowCompletedEvent;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class WorkflowCompletedListener
{
    public function handle(WorkflowCompletedEvent $event): void
    {
        $workflow = $event->workflow;
        // 兼容你 Command 里传的第二个参数名称
        $cozeResult = $event->history ?? $event->cozeResult ?? [];

        Log::info("【Listener 启动】准备处理工作流 ID: {$workflow->id}");

        if ($event->isFailed) {
            $workflow->update(['status' => -1]);
            return;
        }

        // 🚨 新增：动态挂载处理器进行数据清洗
        $config = config("center.workflow.{$workflow->type}") ?: [];
        $handlerClass = $config['handler_class'] ?? null;
        $finalData = $cozeResult; // 默认保留原始数据

        if ($handlerClass && class_exists($handlerClass)) {
            try {
                $handler = new $handlerClass();
                // 洗出包含 'url' 字段的干净数据
                $finalData = $handler->parseOutput($cozeResult);
            } catch (\Exception $e) {
                Log::error("【Listener】Handler 解析失败: " . $e->getMessage());
                // 如果解析失败，让状态变回 -1
                $workflow->update(['status' => -1]);
                return;
            }
        }

        $tokenCount = (int) (data_get($cozeResult, 'usage.token_count', data_get($cozeResult, 'token', 0)) ?? 0);
        if (($config['billing_mode'] ?? 'fixed') === 'token') {
            $ratio = $config['token_ratio'] ?? 100;
            $finalCost = $tokenCount > 0 ? (int) ceil($tokenCount / $ratio) : 0;
        } else {
            $finalCost = (float) ($config['base_fee'] ?? 0);
        }

        try {
            // 开启事务，确保数据保存和扣费同生共死
            DB::transaction(function () use ($workflow, $config, $cozeResult) {

                // 1. 🛑 废除旧的 Handler 清洗逻辑，直接把最完整原始的 JSON 存入数据库
                $workflow->output_data = $cozeResult;

                // 2. 🔍 提取原始 Token 消耗 (支持不同的 Coze JSON 结构兜底)
                $tokenCount = 0;
                if (isset($cozeResult['usage']['token_count'])) {
                    $tokenCount = (int) $cozeResult['usage']['token_count'];
                } elseif (isset($cozeResult['token'])) {
                    $tokenCount = (int) $cozeResult['token'];
                }

                // 3. 🧮 贯彻计费逻辑：算出最终费用
                $finalCost = 0;
                if (($config['billing_mode'] ?? 'fixed') === 'token') {
                    // Token 模式：按照汇率向上取整
                    $ratio = $config['token_ratio'] ?? 100;
                    $finalCost = $tokenCount > 0 ? (int) ceil($tokenCount / $ratio) : 0;
                } else {
                    // 固定一口价模式
                    $finalCost = $config['base_fee'] ?? 0;
                }

                // 4. 💸 执行精准扣费 (只有产生费用才扣余额)
                if ($finalCost > 0 && $workflow->user) {
                    (new UserActions())->walletChange(
                        point_type: 'balance',
                        user_id: (int) $workflow->user_id,
                        type: false,
                        price: $finalCost,
                        detail: '工作流消耗，执行编号:' . $workflow->id,
                        order_id: null,
                        transaction_type: UserTransaction::TransactionType_workflow,
                        transaction_data: [
                            'workflow_id' => $workflow->id,
                        ],
                        transaction_at: Carbon::now(),
                    );
                    Log::info("【计费成功】订单 {$workflow->id} 消耗 {$tokenCount} Token，实际扣除 {$finalCost} 余额");
                }

                // 5. 封板订单，记录成本
                $workflow->cost = $finalCost;         // 记录花了多少钱
                $workflow->token_usage = $tokenCount; // 记录消耗的原始 Token
                $workflow->status = 2;                // 标记为成功

                $workflow->save();
            });

            Log::info("【Listener 成功】数据库已更新，状态已变为 2");

        } catch (RunException $e) {
            $workflow->forceFill([
                'status' => -2,
                'output_data' => $finalData,
                'cost' => $finalCost,
                'token_usage' => $tokenCount,
            ])->save();

            Log::warning("【Listener 待结算】订单 {$workflow->id} 结果已留存，余额不足暂不展示");
        } catch (\Exception $e) {
            Log::error("【Listener 崩溃】错误原因: " . $e->getMessage());
            // 事务失败，标记为执行失败
            $workflow->update(['status' => -1]);
        }
    }
}
