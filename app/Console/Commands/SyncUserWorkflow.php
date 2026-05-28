<?php

namespace App\Console\Commands;

use App\Exceptions\RunException;
use App\Models\UserTransaction;
use App\Models\UserWorkflow;
use App\Services\UserActions;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncUserWorkflow extends Command
{
    protected $signature = 'app:sync-workflow';
    protected $description = '工作流异步结果轮询与财务结算工具';

    // 定义常量，消除魔法数字
    const API_TIMEOUT = 10;
    const DEFAULT_TOKEN_RATIO = 100;

    public function handle()
    {
        // 🚨 关键：加锁防止并发重复处理定时任务 (规范 2)
        $lock = Cache::lock('sync_workflow_lock', 600);

        try {
            if ($lock->get()) {
                $this->processPendingWorkflows();
            }
        } catch (\Exception $e) {
            // 🚨 关键：顶层异常捕获与日志记录 (规范 3)
            Log::error("轮询脚本运行异常: " . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
        } finally {
            $lock->release();
        }
    }

    /**
     * 处理待同步的工作流记录
     */
    private function processPendingWorkflows(): void
    {
        // 1. 查询所有正在执行中（status=1）的记录
        $list = UserWorkflow::query()
            ->where('status', 1)
            ->get(['id', 'user_id', 'type', 'execute_id']);

        foreach ($list as $item) {
            // 2. 从配置获取真实的 workflow_id
            $workflowId = config("center.workflow.{$item->type}.workflow_id");
            if (!$workflowId) {
                Log::error("同步失败：未找到类型 {$item->type} 对应的 workflow_id 配置", ['workflow_record_id' => $item->id]);
                continue;
            }

            // 3. 调用外部 Coze API 获取状态
            $res = $this->callCozeApi($workflowId, $item->execute_id);
            $history = $res['data'][0] ?? null;

            if (!$history || !isset($history['execute_status'])) {
                continue;
            }

            $status = $history['execute_status'];

            if ($status === 'Success') {
                $this->handleSuccessWorkflow($item, $history);
            } elseif ($status === 'Fail') {
                $this->handleFailWorkflow($item);
            } else {
                $this->line("记录 [{$item->id}] 仍在执行中...");
            }
        }
    }

    /**
     * 处理执行成功的工作流（计费与状态更新）
     */
    private function handleSuccessWorkflow(UserWorkflow $item, array $history): void
    {
        // 1. 获取配置项
        $config = config("center.workflow.{$item->type}");

        // 2. 提取 Token 与 Count（使用安全解析方法）
        $tokenCount = $history['usage']['token_count'] ?? $history['token'] ?? 0;
        $count = $this->extractCountSafely($history);

        // 3. 🧮 计算扣费金额
        $ratio = $config['token_ratio'] ?? self::DEFAULT_TOKEN_RATIO;
        $baseFee = $config['base_fee'] ?? 0;

        $tokenCost = $tokenCount > 0 ? (int) ceil($tokenCount / $ratio) : 0;
        $countCost = $count * $baseFee;
        $finalCost = $tokenCost + $countCost;

        $this->info("记录 [{$item->id}] 结算：Token({$tokenCount})扣除 {$tokenCost}，Count({$count}次)扣除 {$countCost}，总扣费：{$finalCost}");

        // 🚨 关键：强制事务包裹财务操作 (规范 2)
        try {
            DB::transaction(function () use ($item, $history, $finalCost, $tokenCount) {
            // 4. 重新获取最新记录（利用悲观锁预留空间，如果这里涉及到并发检查可加 lockForUpdate）
            $workflowRecord = UserWorkflow::with('user')->find($item->id);

            // 5. 调用统一的钱包操作类进行扣费 (规范 2)
            if ($finalCost > 0 && $workflowRecord->user) {
                $userAction = new UserActions();
                $userAction->walletChange(
                    point_type: 'balance',
                    user_id: $workflowRecord->user_id,
                    type: false, // false 表示扣减
                    price: $finalCost,
                    detail: '工作流消耗，执行编号:' . $workflowRecord->id,
                    order_id: null,
                    transaction_type: UserTransaction::TransactionType_workflow,
                    transaction_data: [
                        'workflow_id' => $workflowRecord->id,
                    ],
                    transaction_at: Carbon::now()
                );
            }
            // 6. 特殊处理：如果是 clean_personal_info 类型，需要将结果保存到 user_personal_infos 表
            if ($item->type === 'clean_personal_info') {
                $this->handleCleanPersonalInfoResult($workflowRecord, $history);
            }

            // 7. 封板记录并存入原始 JSON
            $workflowRecord->update([
                'status'      => 2,
                'output_data' => $history,
                'cost'        => $finalCost,
                'token_usage' => $tokenCount
            ]);

            });
        } catch (RunException $e) {
            UserWorkflow::where('id', $item->id)->update([
                'status' => -2,
                'output_data' => $history,
                'cost' => $finalCost,
                'token_usage' => $tokenCount,
            ]);

            $this->warn("记录 [{$item->id}] 结果已留存，余额不足暂不展示");
        }
    }

    /**
     * 处理执行失败的工作流
     */
    private function handleFailWorkflow(UserWorkflow $item): void
    {
        $this->error("记录 [{$item->id}] 执行失败");
        UserWorkflow::where('id', $item->id)->update(['status' => -1]);
    }

    /**
     * 安全解析多层嵌套的 JSON 提取 Count (规范 3)
     */
    private function extractCountSafely(array $history): int
    {
        if (empty($history['output'])) {
            return 0;
        }

        // 第一层解析
        $firstLayer = json_decode($history['output'], true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($firstLayer) || empty($firstLayer['Output'])) {
            return 0;
        }

        // 第二层解析 (Coze 特有的嵌套结构)
        $secondLayer = is_string($firstLayer['Output']) ? json_decode($firstLayer['Output'], true) : $firstLayer['Output'];

        if (json_last_error() === JSON_ERROR_NONE && is_array($secondLayer) && isset($secondLayer['count'])) {
            return (int) $secondLayer['count'];
        }

        return 0;
    }

    /**
     * 带有防抖和容错机制的外部 API 调用 (规范 3)
     */
    private function callCozeApi(string $workflowId, string $executeId): ?array
    {
        $cozeToken = \config('center.workflow.coze_token');
        $url = "https://api.coze.cn/v1/workflows/{$workflowId}/run_histories/{$executeId}";

        // 🚨 关键：强制 try-catch 与防抖超时设置
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $cozeToken,
                'Content-Type'  => 'application/json',
            ])
                ->timeout(self::API_TIMEOUT) // 防抖：最多等待 10 秒
                ->get($url);

            if ($response->successful()) {
                return $response->json();
            }

            Log::error("查询 Coze 状态失败 (HTTP 状态码异常)", [
                'execute_id' => $executeId,
                'status'     => $response->status(),
                'body'       => $response->body()
            ]);

            return null;

        } catch (\Exception $e) {
            // 🚨 关键：记录详细的连接/超时错误日志
            Log::error("查询 Coze 接口发生致命异常: " . $e->getMessage(), [
                'execute_id' => $executeId
            ]);
            return null;
        }
    }
    private function handleCleanPersonalInfoResult(\App\Models\UserWorkflow $workflowRecord, array $history): void
    {
        try {
            $rawOutput = $history['output'] ?? '';
            $decodedOutput = json_decode($rawOutput, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                \Illuminate\Support\Facades\Log::error("解析 clean_personal_info 结果失败", ['id' => $workflowRecord->id]);
                return;
            }

            $panorama = '';
            $motif = '';

            if (isset($decodedOutput['Output'])) {
                $outputData = is_string($decodedOutput['Output']) ? json_decode($decodedOutput['Output'], true) : $decodedOutput['Output'];
                if (is_array($outputData)) {
                    $panorama = $outputData['panorama'] ?? '';
                    $motif = $outputData['motif'] ?? $outputData['motifs'] ?? '';
                    if (empty($motif)) {
                        $motifArray = array_filter([$outputData['motifs1'] ?? '', $outputData['motifs2'] ?? '', $outputData['motifs3'] ?? '']);
                        $motif = implode("\n\n", $motifArray);
                    }
                }
            }

            // 安全落库：强制 type 为短标题，长文本存入 content
            if (!empty($panorama)) {
                \App\Models\UserPersonalInfo::updateOrCreate(
                    ['user_id' => $workflowRecord->user_id, 'type' => '全景信息'],
                    ['title' => '个人全景信息', 'content' => is_string($panorama) ? $panorama : json_encode($panorama, JSON_UNESCAPED_UNICODE)]
                );
            }

            if (!empty($motif)) {
                \App\Models\UserPersonalInfo::updateOrCreate(
                    ['user_id' => $workflowRecord->user_id, 'type' => '核心母题'],
                    ['title' => '核心母题', 'content' => is_string($motif) ? $motif : json_encode($motif, JSON_UNESCAPED_UNICODE)]
                );
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("处理 clean_personal_info 异常: " . $e->getMessage(), ['workflow_id' => $workflowRecord->id]);
        }
    }

}
