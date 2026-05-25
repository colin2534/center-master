<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\UserWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiWorkflowController extends Controller
{
    public function run(Request $request)
    {
        // 1. 验证基础参数 (建议后续将具体业务字段的验证下沉到 Handler)
        $validated = $request->validate([
            'type'       => 'required|string',
            'input_data' => 'nullable',
            'title'      => 'nullable|string|max:20',
            'shengming'  => 'nullable|string|max:10',
            'bgm_file'   => 'nullable|file|max:51200',
            'logo_file'  => 'nullable|file|max:5120',
            'user_picture'=> 'nullable|file|max:10240', // 顺手补上形象照的放行
        ]);

        // 2. 获取并校验工作流配置
        $type = $validated['type'];
        $workflowConfig = config("center.workflow.{$type}");
        if (!$workflowConfig) {
            return $this->Error("找不到类型为 [{$type}] 的工作流配置", 400);
        }

        // 3. 身份与余额检查
        $user = auth()->user();
        if (!$user) return $this->Error('请登录后操作', 401);

        $baseFee = $workflowConfig['base_fee'] ?? 0;
        if ($user->wallet->workflow_points < $baseFee) {
            return $this->Error("算力不足，需要 {$baseFee} 点，当前仅有 {$user->wallet->workflow_points} 点", 400);
        }

        // --- 🚀 核心逻辑重构开始 ---

        // 4. 数据初始化与映射处理
        $inputData = $request->input('input_data', []);

        // 🔥 关键改动 1：先执行映射和默认值填充，拿到规范化的数组
        $normalizedInput = $this->normalizeInput($type, $inputData);

        // 5. 个人知识库注入 (直接注入到 normalizedInput 中)
        if ($workflowConfig['require_personal_info'] ?? false) {
            $personalInfos = \App\Models\UserPersonalInfo::where('user_id', $user->id)->get();
            $panorama = $personalInfos->where('type', '全景信息')->first();
            $motif = $personalInfos->where('type', '核心母题')->first();

            if (!$panorama || !$motif) {
                return $this->Error('请先配置您的全景信息与核心母题', 403, ['action' => 'need_personal_info']);
            }
            $mapping = $workflowConfig['input_mapping']['fields'] ?? [];
            $normalizedInput[$mapping['panorama'] ?? 'panorama'] = $panorama->content;
            $normalizedInput[$mapping['motif'] ?? 'motif'] = $motif->content;
        }

        // 6. 🚀 动态调用 Handler (接管文件上传、脏数据清洗、最终参数校验)
        $attachmentIds = [];
        $handlerClass = $workflowConfig['handler_class'] ?? null;
        if ($handlerClass && class_exists($handlerClass)) {
            /** @var \App\Services\Workflow\Handlers\BaseHandler $handler */
            $handler = new $handlerClass();

            try {
                // 将 Request 对象传给 Handler，它会提取文件、转公网 URL 并合并到 normalizedInput
                //$normalizedInput = $handler->prepareInput($normalizedInput, $request);
                // ✅ 现在改成这样（加一个 method_exists 判断）：
                if (method_exists($handler, 'prepareInput')) {
                    $normalizedInput = $handler->prepareInput($normalizedInput, $request);
                }
                // 执行最终的业务层校验（如 prompt 长度、是否传了图等）
                if (method_exists($handler, 'validateInput')) {
                    $handler->validateInput($normalizedInput);
                }

                // 获取 Handler 在上传过程中记录的附件 IDs（便于前端展示或后续清理）
                if (method_exists($handler, 'getAttachmentIds')) {
                    $attachmentIds = $handler->getAttachmentIds();
                }
            } catch (\Exception $e) {
                return $this->Error($e->getMessage(), 400);
            }
        }

        // --- 🚀 核心逻辑重构结束 ---

        // 7. 调用 Coze API
        // 🔥 关键改动 2：直接传入已经被 Handler 清洗得干干净净的 $normalizedInput
        $executeId = $this->callCozeWorkflow($workflowConfig['workflow_id'], $normalizedInput, $type);
        if (!$executeId) {
            return response()->json(['code' => 500, 'msg' => 'AI 引擎启动失败']);
        }

        // 8. 创建本地记录
        try {
            $record = \App\Models\UserWorkflow::create([
                'user_id'    => $user->id,
                'type'       => $type,
                'input_data' => $inputData, // 数据库里保留用户的原始输入
                'execute_id' => $executeId,
                'status'     => 1,
            ]);

            return response()->json([
                'code' => 200,
                'msg'  => '提交成功',
                'data' => [
                    'record_id'      => (int)$record->id,
                    'execute_id'     => (string)$executeId,
                    'attachment_ids' => $attachmentIds,
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json(['code' => 500, 'msg' => '记录保存失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 轮询检查工作流状态 (前端每 3 秒调用一次)
     */
    public function check(Request $request)
    {
        $recordId = $request->input('record_id');

        if (!$recordId) {
            return response()->json(['code' => 400, 'msg' => '缺少 record_id 参数']);
        }

        $workflow = UserWorkflow::find($recordId);

        if (!$workflow) {
            return response()->json(['code' => 400, 'msg' => '未找到该工作流记录']);
        }

        // 🚨 统一成功响应，前端依赖 res.data.status 判断进度
        return response()->json([
            'code'   => 200,
            'msg'    => '查询成功',
            'data'   => [
                'status'      => (int) $workflow->status,
                'output_data' => $workflow->output_data,
                // 将时间格式化为标准 W3C 格式以防前端报错
                'updated_at'  => $workflow->updated_at ? $workflow->updated_at->format(DATE_W3C) : null,
            ]
        ]);
    }

    /**
     * 私有方法：请求 Coze API
     */
    /**
     * 🚀 私有方法重构：请求 Coze API
     * (移除了内部的 normalizeInput，因为在 Handler 之前已经做过了)
     */
    private function callCozeWorkflow(string $workflowId, array $normalizedInput, string $workflowType = '')
    {
        $cozeToken = \config('center.workflow.coze_token');

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $cozeToken,
                'Content-Type'  => 'application/json',
            ])->post("https://api.coze.cn/v1/workflow/run", [
                'workflow_id' => $workflowId,
                // 💡 核心防坑：强制保证参数传给 Coze 的是 JSON Object "{}"，而不是 Array "[]"
                'parameters'  => empty($normalizedInput) ? new \stdClass() : $normalizedInput,
                'is_async'    => true,
            ]);

            if ($response->successful()) {
                $data = $response->json();

                if (isset($data['code']) && $data['code'] !== 0) {
                    Log::error('Coze 异步启动业务报错', [
                        'response' => $data,
                        'normalized_input' => $normalizedInput,
                        'workflow_type' => $workflowType
                    ]);
                    return null;
                }
                return $data['execute_id'] ?? $data['data']['execute_id'] ?? null;
            }

            Log::error('Coze API 请求失败', [
                'status' => $response->status(),
                'body'   => $response->body()
            ]);
            return null;

        } catch (\Exception $e) {
            Log::error('Coze API 网络异常', ['message' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * 🚀 私有方法重构：规范化输入数据
     * (移除了对 default_values 的复杂处理，因为已在 run 方法顶层或 Handler 中处理)
     */
    private function normalizeInput(string $workflowType, array $inputData): array
    {
        $config = config("center.workflow.{$workflowType}");
        if (!isset($config['input_mapping'])) {
            return $inputData;
        }

        $mapping = $config['input_mapping'];
        // 提取默认值作为基础
        $normalized = $mapping['default_values'] ?? [];

        // 映射字段：用户输入字段 -> Coze 参数字段
        foreach ($mapping['fields'] ?? [] as $userField => $cozeField) {
            if (isset($inputData[$userField])) {
                $normalized[$cozeField] = $inputData[$userField];
            }
        }

        // 单文本 fallback
        if (isset($inputData['text']) && empty(array_filter($inputData, fn($k) => $k !== 'text', ARRAY_FILTER_USE_KEY))) {
            $firstField = array_key_first($mapping['fields'] ?? []);
            if ($firstField && !isset($normalized[$mapping['fields'][$firstField]])) {
                $normalized[$mapping['fields'][$firstField]] = $inputData['text'];
            }
        }

        return $normalized;
    }


    /**
     * 获取用户 AI 运行记录（仅基础信息，不含输出内容）
     */
    public function records(Request $request)
    {
        $user = $request->user('web');
        if (!$user) {
            return response()->json(['code' => 401, 'msg' => '请登录后操作']);
        }

        $workflowConfigs = config('center.workflow', []);

        // --- 🚨 物理强制解析页码 (核心修复点) ---
        $page = 1;
        // 直接解析 $_SERVER['REQUEST_URI']，不依赖 $request->query()
        if (isset($_SERVER['REQUEST_URI'])) {
            if (preg_match('/[?&]page=(\d+)/', $_SERVER['REQUEST_URI'], $matches)) {
                $page = (int) $matches[1];
            }
        }
        // 如果上面没抓到，最后尝试一次常规抓取
        if ($page <= 1) {
            $page = (int) $request->input('page', 1);
        }
        if ($page < 1) $page = 1;
        // --- 🚨 物理强制解析页码结束 ---

        $perPage = 10;
        $offset = ($page - 1) * $perPage;

        // 获取总数
        $query = \App\Models\UserWorkflow::where('user_id', $user->id);
        $total = $query->count();

        // 物理分页查询
        $records = \App\Models\UserWorkflow::where('user_id', $user->id)
            ->select(['id', 'type', 'status', 'output_data', 'created_at','cost'])
            ->orderBy('created_at', 'desc')
            ->skip($offset)
            ->take($perPage)
            ->get();

        $items = $records->map(function ($item) use ($workflowConfigs) {
            $config = $workflowConfigs[$item->type] ?? [];
            $modelName = $config['name'] ?? '未知工具';
            // 直接使用数据库中存储的 cost 字段
            $cost = $item->cost ?? 0;
            // 如果 cost 为 0，后备使用基础费用配置
            if ($cost == 0) {
                $cost = $config['base_fee'] ?? 0;
            }

            return [
                'id'         => $item->id,
                'model_name' => $modelName,
                'status'     => (int)$item->status,
                'cost'       => $cost,
                'time'       => $item->created_at->format(DATE_W3C),
            ];
        });

        return response()->json([
            'code' => 200,
            'data' => [
                'current_page' => $page, // 强制使用我们截取的页码
                'last_page'    => (int) ceil($total / $perPage),
                'per_page'     => $perPage,
                'total'        => $total,
                'data'         => $items->values()->all(),
            ]
        ]);
    }
    /**
     * 获取单条 AI 运行记录的详细内容
     */
    public function show(Request $request, $id)
    {
        // 1. 严格限制只能看自己的记录
        $record = \App\Models\UserWorkflow::where('user_id', $request->user()->id)->findOrFail($id);

        // 2. 读取配置，方便前端知道该用哪个 Output 组件渲染
        $config = config('center.workflow.' . $record->type);

        return response()->json([
            'code' => 200,
            'data' => [
                'id' => $record->id,
                'type' => $record->type,
                'status' => $record->status,
                'input_data' => $record->input_data,   // 用户的提示词
                'output_data' => $record->output_data, // AI 生成的结果
                // 把配置里的核心字段也传给前端
                'category' => $config['category'] ?? 'uncategorized',
                'output_component' => $config['output_component'] ?? null,
                'name' => $config['name'] ?? '未知工具',
            ]
        ]);
    }

    /**
     * 算力充值 - 创建充值订单
     */
    public function recharge(Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
        ], [
            'amount.required' => '请输入充值金额',
            'amount.numeric' => '充值金额必须是数字',
            'amount.min' => '充值金额最小为 0.01 元',
        ]);

        $user = $request->user('web');
        $amount = $validated['amount'];

        // 获取充值比例
        $exchangeRate = config('center.workflow.exchange_rate', 1000);
        $workflowPoints = bcmul($amount, $exchangeRate, 2);

        // 创建订单
        try {
            $order = \App\Services\OrderAction::create(
                user: $user,
                order_price: $amount,
                detail: "算力充值 {$amount} 元 (兑换 {$workflowPoints} 算力积分)",
                goods_type: \App\Models\Order::goods_workflow,
                goods_id: 0,
                goods_data: [
                    'exchange_rate' => $exchangeRate,
                    'workflow_points' => $workflowPoints,
                ],
                expired_at: \Carbon\Carbon::now()->addMinutes(30),
                mch_id: \config('center.workflow.use_order_merchants')
            );

            return response()->json([
                'code' => 200,
                'msg' => '订单创建成功',
                'data' => [
                    'order_id' => $order->id,
                    'out_trade_no' => $order->out_trade_no,
                    'amount' => $amount,
                    'workflow_points' => $workflowPoints,
                    'exchange_rate' => $exchangeRate,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'msg' => '订单创建失败：' . $e->getMessage()
            ]);
        }
    }

    //这是一个测试方法
//    public function debugFetch($id)
//    {
//        // 🚨 请确保这里换成了你真实的表名
//        $record = \Illuminate\Support\Facades\DB::table('user_workflows')->find($id);
//
//        if (!$record) {
//            return response()->json(['code' => 404, 'msg' => '找不到这条记录']);
//        }
//
//        // 1. 取出数据库里的 output_data 字符串
//        $outputDataStr = $record->output_data;
//
//        // 2. 解开数据库的这层 JSON
//        $outputDataArray = is_string($outputDataStr) ? json_decode($outputDataStr, true) : (array)$outputDataStr;
//
//        // 3. 提取出真正的 Coze 原始返回字符串（它藏在 content 键里面）
//        $cozeRawString = $outputDataArray['content'] ?? '';
//
//        // 4. 组装成 Handler 期望的格式（Handler 第一步是读取 $rawOutput['output']）
//        $handlerInput = [
//            'output' => $cozeRawString
//        ];
//
//        // 5. 见证奇迹的时刻：调用我们修好的 Handler 进行双层扒皮解析！
//        $parsedResult = \App\Services\Workflow\Handlers\CopywritingHandler::parseOutput($handlerInput);
//
//        return response()->json([
//            'code' => 0,
//            'data' => [
//                'status' => 2,
//                'result' => $parsedResult
//            ]
//        ]);
//    }
}
