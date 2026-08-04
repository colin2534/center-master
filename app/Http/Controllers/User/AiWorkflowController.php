<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Exceptions\RunException;
use App\Models\AiApiIntegration;
use App\Models\UserTransaction;
use App\Models\User;
use App\Models\UserWorkflow;
use App\Services\UserActions;
use App\Services\Workflow\MomentsContentPrompt;
use App\Services\Workflow\HumanizerPrompt;
use App\Services\Workflow\ProductAssetCleanerPrompt;
use App\Services\Workflow\WechatArticlePrompt;
use App\Services\Workflow\YunwuBilling;
use App\Services\Workflow\XiaohongshuContentPrompt;
use App\Services\Workflow\XianyuRewritePrompt;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiWorkflowController extends Controller
{
    public function stream(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|string',
            'input_data' => 'nullable',
            'client_request_id' => 'nullable|string|max:120',
            'revision_instruction' => 'nullable|string|max:1000',
            'conversation' => 'nullable|string|max:20000',
        ]);

        $type = $validated['type'];
        if (!in_array($type, ['private_domain_moments', 'public_domain_xianyu_rewrite'], true)) {
            return response()->json(['code' => 400, 'msg' => '该工具暂不支持流式对话']);
        }

        $workflowConfig = config("center.workflow.{$type}");
        if (!$workflowConfig) {
            return response()->json(['code' => 400, 'msg' => '未找到对应工具配置']);
        }

        $user = auth()->user();
        if (!$user) {
            return response()->json(['code' => 401, 'msg' => '请登录后操作']);
        }

        $inputData = $request->input('input_data', []);
        $normalizedInput = $this->normalizeInput($type, is_array($inputData) ? $inputData : []);

        if ($workflowConfig['require_personal_info'] ?? false) {
            $assets = $this->resolveProductAssets($user, $normalizedInput);

            if (!$assets) {
                return response()->json(['code' => 403, 'msg' => '请先配置您的产品资产与核心母题', 'action' => 'need_personal_info']);
            }

            $mapping = $workflowConfig['input_mapping']['fields'] ?? [];
            $normalizedInput[$mapping['panorama'] ?? 'panorama'] = $assets['panorama'];
            $normalizedInput[$mapping['motif'] ?? 'motif'] = $assets['motif'];
        }

        if ($balanceResponse = $this->ensureSufficientBalance($user, $workflowConfig, $normalizedInput)) {
            return $balanceResponse;
        }

        $revisionInstruction = trim((string) ($validated['revision_instruction'] ?? ''));
        $conversation = json_decode((string) ($validated['conversation'] ?? '[]'), true);
        if (!is_array($conversation)) {
            $conversation = [];
        }

        $messages = $this->buildStreamingWorkflowMessages($type, $normalizedInput, $revisionInstruction, $conversation);
        $model = (string) ($workflowConfig['model'] ?? config('center.workflow.yunwu.chat_model', 'gpt-5.5'));
        $recordInputData = is_array($inputData) ? $inputData : [];
        $clientRequestId = (string) ($validated['client_request_id'] ?? '');
        if ($clientRequestId !== '') {
            $recordInputData['_client_request_id'] = $clientRequestId;
        }

        return response()->stream(function () use ($messages, $model, $user, $type, $recordInputData, $workflowConfig) {
            @set_time_limit(max(360, (int) config('center.workflow.yunwu.chat_timeout', 300) + 60));
            $fullText = '';
            $usage = [];
            $billing = [];
            $record = null;

            try {
                $this->streamYunwuChatText($messages, $model, function (string $delta) use (&$fullText) {
                    $fullText .= $delta;
                    $this->emitSse('delta', ['content' => $delta]);
                }, $usage);

                $billing = $this->yunwuBilling()->chat($model, $usage, ['usage' => $usage]);
                $record = UserWorkflow::create([
                    'user_id' => $user->id,
                    'type' => $type,
                    'input_data' => $recordInputData,
                    'execute_id' => 'ai_'.str_replace('-', '', (string) \Illuminate\Support\Str::uuid()),
                    'status' => 2,
                    'output_data' => [
                        'Script' => $fullText,
                        'StructureAnalysis' => '',
                        'streamed' => true,
                    ],
                    'token_usage' => (int) ($usage['total_tokens'] ?? 0),
                    'cost' => 0,
                ]);

                $this->chargeWorkflowUsage($user, $record, $workflowConfig, $billing);
                $record = $record->fresh();

                $this->emitSse('done', [
                    'record_id' => (int) $record->id,
                    'output_data' => $record->output_data,
                ]);
            } catch (RunException $e) {
                if ($record instanceof UserWorkflow) {
                    $this->markWorkflowPendingSettlement($record, $billing);
                }
                $this->emitSse('error', ['message' => '余额不足，请联系微信 colin2534 进行人工充值。']);
            } catch (\Throwable $e) {
                Log::error('AI workflow stream failed', [
                    'message' => $e->getMessage(),
                    'workflow_type' => $type,
                ]);
                $this->emitSse('error', ['message' => 'AI 服务暂时繁忙，请稍后重试']);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function run(Request $request)
    {
        // 1. 验证基础参数 (建议后续将具体业务字段的验证下沉到 Handler)
        $validated = $request->validate([
            'type'       => 'required|string',
            'input_data' => 'nullable',
            'title'      => 'nullable|string|max:20',
            'shengming'  => 'nullable|string|max:10',
            'client_request_id' => 'nullable|string|max:120',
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

        // --- 🚀 核心逻辑重构开始 ---

        // 4. 数据初始化与映射处理
        $inputData = $request->input('input_data', []);
        $clientRequestId = (string) ($validated['client_request_id'] ?? '');
        $recordInputData = is_array($inputData) ? $inputData : [];
        if ($clientRequestId !== '') {
            $recordInputData['_client_request_id'] = $clientRequestId;
        }

        // 🔥 关键改动 1：先执行映射和默认值填充，拿到规范化的数组
        $normalizedInput = $this->normalizeInput($type, $inputData);

        // 5. 个人知识库注入 (直接注入到 normalizedInput 中)
        if ($workflowConfig['require_personal_info'] ?? false) {
            $assets = $this->resolveProductAssets($user, $normalizedInput);

            if (!$assets) {
                return $this->Error('请先配置您的全景信息与核心母题', 403, ['action' => 'need_personal_info']);
            }
            $mapping = $workflowConfig['input_mapping']['fields'] ?? [];
            $normalizedInput[$mapping['panorama'] ?? 'panorama'] = $assets['panorama'];
            $normalizedInput[$mapping['motif'] ?? 'motif'] = $assets['motif'];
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
        if ($balanceResponse = $this->ensureSufficientBalance($user, $workflowConfig, $normalizedInput)) {
            return $balanceResponse;
        }

        $provider = $workflowConfig['provider'] ?? null;
        if (in_array($provider, ['yunwu_chat', 'yunwu_moments', 'yunwu_xiaohongshu', 'yunwu_xianyu', 'yunwu_wechat_article', 'yunwu_image'], true)) {
            try {
                @set_time_limit(max(360, (int) config('center.workflow.yunwu.chat_timeout', 300) + 60));

                $existing = $this->findRecentDuplicateWorkflow($user->id, $type, $clientRequestId);
                if ($existing) {
                    $existing = $this->settlePendingWorkflowIfPossible($existing, $workflowConfig);

                    return response()->json([
                        'code' => 200,
                        'msg' => '提交成功',
                        'data' => [
                            'record_id' => (int) $existing->id,
                            'execute_id' => (string) $existing->execute_id,
                            'status' => (int) $existing->status,
                            'output_data' => (int) $existing->status === -2 ? null : $existing->output_data,
                            'attachment_ids' => $attachmentIds,
                        ],
                    ]);
                }

                $result = match ($provider) {
                    'yunwu_moments' => $this->callYunwuMomentsGenerator($normalizedInput, $workflowConfig),
                    'yunwu_xiaohongshu' => $this->callYunwuXiaohongshuGenerator($normalizedInput, $workflowConfig),
                    'yunwu_xianyu' => $this->callYunwuXianyuRewrite($normalizedInput, $workflowConfig),
                    'yunwu_wechat_article' => $this->callYunwuWechatArticleGenerator($normalizedInput, $workflowConfig),
                    'yunwu_image' => $this->callYunwuImageWorkflow($normalizedInput, $workflowConfig),
                    default => $this->callYunwuProductAssetCleaner($normalizedInput, $workflowConfig),
                };

                $record = UserWorkflow::create([
                    'user_id' => $user->id,
                    'type' => $type,
                    'input_data' => $recordInputData,
                    'execute_id' => $result['execute_id'],
                    'status' => 2,
                    'output_data' => $result['output_data'],
                    'token_usage' => $result['token_usage'] ?? 0,
                    'cost' => 0,
                ]);

                try {
                    $this->chargeWorkflowUsage($user, $record, $workflowConfig, $result['billing'] ?? []);
                    $record = $record->fresh();
                } catch (RunException $e) {
                    $this->markWorkflowPendingSettlement($record, $result['billing'] ?? []);

                    return response()->json([
                        'code' => 402,
                        'msg' => '余额不足，结果已留存但暂不展示。请联系微信 colin2534 进行人工充值。',
                        'data' => [
                            'record_id' => (int) $record->id,
                            'status' => -2,
                        ],
                    ], 402);
                }

                return response()->json([
                    'code' => 200,
                    'msg' => '提交成功',
                    'data' => [
                        'record_id' => (int) $record->id,
                        'execute_id' => (string) $record->execute_id,
                        'status' => 2,
                        'output_data' => $record->output_data,
                        'attachment_ids' => $attachmentIds,
                    ],
                ]);
            } catch (\Exception $e) {
                Log::error('AI workflow call failed', [
                    'message' => $e->getMessage(),
                    'workflow_type' => $type,
                    'provider' => $provider,
                ]);

                return response()->json([
                    'code' => 500,
                    'msg' => $this->workflowFailureMessage($e),
                ], 500);
            }
        }

        $normalizedInput = $this->applyHumanizerToCozeInput($type, $normalizedInput);
        $executeId = $this->callCozeWorkflow($workflowConfig['workflow_id'], $normalizedInput, $type);
        if (!$executeId) {
            return response()->json(['code' => 500, 'msg' => 'AI 引擎启动失败']);
        }

        // 8. 创建本地记录
        try {
            $record = \App\Models\UserWorkflow::create([
                'user_id'    => $user->id,
                'type'       => $type,
                'input_data' => $recordInputData, // 数据库里保留用户的原始输入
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

        $workflow = UserWorkflow::where('user_id', $request->user()->id)->find($recordId);

        if (!$workflow) {
            return response()->json(['code' => 400, 'msg' => '未找到该工作流记录']);
        }

        $workflowConfig = config("center.workflow.{$workflow->type}", []);
        $workflow = $this->settlePendingWorkflowIfPossible($workflow, is_array($workflowConfig) ? $workflowConfig : []);

        // 🚨 统一成功响应，前端依赖 res.data.status 判断进度
        return response()->json([
            'code'   => 200,
            'msg'    => '查询成功',
            'data'   => [
                'status'      => (int) $workflow->status,
                'output_data' => (int) $workflow->status === -2 ? null : $workflow->output_data,
                // 将时间格式化为标准 W3C 格式以防前端报错
                'updated_at'  => $workflow->updated_at ? $workflow->updated_at->format(DATE_W3C) : null,
            ]
        ]);
    }

    public function generateMomentsImage(Request $request)
    {
        @set_time_limit(max(360, (int) config('center.workflow.yunwu.image_timeout', 240) + 120));

        $validated = $request->validate([
            'script' => 'required|string|max:5000',
            'input_data' => 'nullable|array',
            'client_request_id' => 'nullable|string|max:120',
        ]);

        $user = auth()->user();
        if (!$user) {
            return response()->json(['code' => 401, 'msg' => '请登录后操作'], 401);
        }

        $workflowConfig = config('center.workflow.private_domain_moments');
        if (!$workflowConfig) {
            return response()->json(['code' => 400, 'msg' => '未找到朋友圈工作流配置'], 400);
        }

        $inputData = is_array($validated['input_data'] ?? null) ? $validated['input_data'] : [];
        $normalizedInput = $this->normalizeInput('private_domain_moments', $inputData);
        $assets = $this->resolveProductAssets($user, $normalizedInput);
        if (!$assets) {
            return response()->json(['code' => 403, 'msg' => '请先配置产品资产与核心母题', 'action' => 'need_personal_info'], 403);
        }

        $normalizedInput['panorama'] = $assets['panorama'];
        $normalizedInput['motif'] = $assets['motif'];

        $imageModel = (string) ($workflowConfig['image_model'] ?? config('center.workflow.yunwu.image_model', 'gpt-image-2'));
        $imageWorkflowConfig = [
            'name' => '朋友圈确认文案补图',
            'provider' => 'yunwu_image',
            'image_model' => $imageModel,
        ];

        if ($balanceResponse = $this->ensureSufficientBalance($user, $imageWorkflowConfig, $normalizedInput)) {
            return $balanceResponse;
        }

        $script = trim((string) $validated['script']);
        $imagePrompt = $this->buildMomentsImagePrompt(
            '请根据确认后的朋友圈文案自动选择最适合的真实生活场景，生成适合朋友圈发布的配图。',
            $script,
            $normalizedInput
        );

        try {
            $image = $this->callYunwuImage($imagePrompt, $imageModel);
            $imageUrl = (string) ($image['url'] ?? '');
            if ($imageUrl === '') {
                throw new \RuntimeException('AI 图片生成结果不完整，请重试');
            }

            $record = UserWorkflow::create([
                'user_id' => $user->id,
                'type' => 'private_domain_moments_image',
                'input_data' => [
                    'script' => $script,
                    'input_data' => $inputData,
                    '_client_request_id' => (string) ($validated['client_request_id'] ?? ''),
                ],
                'execute_id' => 'ai_'.str_replace('-', '', (string) \Illuminate\Support\Str::uuid()),
                'status' => 2,
                'output_data' => [
                    'Script' => $script,
                    'ImagePrompt' => $imagePrompt,
                    'ImageUrl' => $imageUrl,
                ],
                'token_usage' => 0,
                'cost' => 0,
            ]);

            try {
                $this->chargeWorkflowUsage($user, $record, $imageWorkflowConfig, $image['billing'] ?? []);
                $record = $record->fresh();
            } catch (RunException $e) {
                $this->markWorkflowPendingSettlement($record, $image['billing'] ?? []);

                return response()->json([
                    'code' => 402,
                    'msg' => '余额不足，图片结果已留存但暂不展示。请联系微信 colin2534 进行人工充值。',
                    'data' => [
                        'record_id' => (int) $record->id,
                        'status' => -2,
                    ],
                ], 402);
            }

            return response()->json([
                'code' => 200,
                'msg' => '配图生成成功',
                'data' => [
                    'record_id' => (int) $record->id,
                    'image_url' => $imageUrl,
                    'image_prompt' => $imagePrompt,
                    'output_data' => $record->output_data,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Moments image generation failed', [
                'message' => $e->getMessage(),
                'user_id' => $user->id,
            ]);

            return response()->json(['code' => 500, 'msg' => '图片生成失败，请稍后重试'], 500);
        }
    }

    private function applyHumanizerToCozeInput(string $type, array $normalizedInput): array
    {
        $platform = match ($type) {
            'xiaohongshu_bomb', 'half_public_xiaohongshu' => 'xiaohongshu',
            'half_public_video_channel_script', 'public_domain_douyin_script' => 'short_video',
            'half_public_wechat' => 'default',
            default => null,
        };

        if ($platform === null) {
            return $normalizedInput;
        }

        $instruction = HumanizerPrompt::compactTextLayer($platform);
        $candidateFields = ['prompt', 'xuanti', 'article', 'content'];

        foreach ($candidateFields as $field) {
            $value = trim((string) ($normalizedInput[$field] ?? ''));
            if ($value === '') {
                continue;
            }

            if (str_contains($value, 'Humanizer表达要求')) {
                return $normalizedInput;
            }

            $normalizedInput[$field] = $value."\n\n【表达要求】\n".$instruction;

            return $normalizedInput;
        }

        $normalizedInput['humanizer_instruction'] = $instruction;

        return $normalizedInput;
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
    private function callYunwuProductAssetCleaner(array $normalizedInput, array $workflowConfig): array
    {
        $apiKey = $this->workflowApiKey(AiApiIntegration::CATEGORY_CHAT, (string) config('center.workflow.yunwu.api_key'));
        if ($apiKey === '') {
            throw new \RuntimeException('AI 服务暂未配置');
        }

        $endpoint = $this->workflowApiUrl(AiApiIntegration::CATEGORY_CHAT, '/chat/completions', (string) config('center.workflow.yunwu.base_url'));
        $model = (string) ($workflowConfig['model'] ?? config('center.workflow.yunwu.chat_model', 'gpt-5.5'));
        $rawInput = $this->extractProductAssetRawInput($normalizedInput);

        $response = $this->workflowChatRequest($apiKey)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->post($endpoint, [
                'model' => $model,
                'messages' => ProductAssetCleanerPrompt::messages($rawInput),
                'temperature' => 0.2,
                'response_format' => ['type' => 'json_object'],
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException('AI 服务暂时不可用，请稍后重试');
        }

        $data = $response->json();
        $content = $data['choices'][0]['message']['content'] ?? '';
        $output = $this->parseYunwuJsonContent((string) $content);

        foreach (['panorama', 'motifs1', 'motifs2', 'motifs3'] as $key) {
            if (!isset($output[$key]) || trim((string) $output[$key]) === '') {
                throw new \RuntimeException('AI 生成结果不完整，请重试');
            }
        }

        return [
            'execute_id' => 'ai_'.str_replace('-', '', (string) \Illuminate\Support\Str::uuid()),
            'output_data' => [
                'panorama' => (string) $output['panorama'],
                'motifs1' => (string) $output['motifs1'],
                'motifs2' => (string) $output['motifs2'],
                'motifs3' => (string) $output['motifs3'],
                'missing_fields' => $output['missing_fields'] ?? [],
                'risk_notes' => $output['risk_notes'] ?? [],
            ],
            'token_usage' => (int) ($data['usage']['total_tokens'] ?? 0),
            'billing' => $this->yunwuBilling()->chat($model, $data['usage'] ?? [], $data),
        ];
    }

    private function callYunwuMomentsGenerator(array $normalizedInput, array $workflowConfig): array
    {
        $model = (string) ($workflowConfig['model'] ?? config('center.workflow.yunwu.chat_model', 'gpt-5.5'));
        $imageModel = (string) ($workflowConfig['image_model'] ?? config('center.workflow.yunwu.image_model', 'gpt-image-2'));

        $chat = $this->callYunwuChatJson(
            MomentsContentPrompt::messages($normalizedInput),
            $model,
            0.5
        );

        $output = $this->parseYunwuJsonContent((string) $chat['content']);
        foreach (['Script', 'StructureAnalysis'] as $key) {
            if (!isset($output[$key]) || trim((string) $output[$key]) === '') {
                throw new \RuntimeException('AI 生成结果不完整，请重试');
            }
        }

        $imageUrl = '';
        $script = (string) $output['Script'];
        $imagePrompt = trim((string) ($output['ImagePrompt'] ?? ''));
        $billings = [$chat['billing'] ?? []];
        if ($this->isTruthy($normalizedInput['is_need_image'] ?? false) && $imagePrompt !== '') {
            $image = $this->callYunwuImage(
                $this->buildMomentsImagePrompt($imagePrompt, $script, $normalizedInput),
                $imageModel
            );
            $imageUrl = (string) ($image['url'] ?? '');
            $billings[] = $image['billing'] ?? [];
        }

        return [
            'execute_id' => 'ai_'.str_replace('-', '', (string) \Illuminate\Support\Str::uuid()),
            'output_data' => [
                'Script' => $script,
                'StructureAnalysis' => (string) $output['StructureAnalysis'],
                'ImagePrompt' => $imagePrompt,
                'ImageUrl' => $imageUrl,
            ],
            'token_usage' => (int) ($chat['usage']['total_tokens'] ?? 0),
            'billing' => $this->yunwuBilling()->combine($billings),
        ];
    }

    private function buildMomentsImagePrompt(string $imagePrompt, string $script, array $normalizedInput): string
    {
        $panorama = \Illuminate\Support\Str::limit((string) ($normalizedInput['panorama'] ?? ''), 900, '...');
        $motif = \Illuminate\Support\Str::limit((string) ($normalizedInput['motif'] ?? ''), 450, '...');

        return <<<PROMPT
你是朋友圈配图设计师。请基于【最终朋友圈文案】、【产品资产】和【配图方向】生成一张适合微信朋友圈发布的 1:1 方图。

【最终朋友圈文案】
{$script}

【产品资产摘要】
{$panorama}

【核心母题】
{$motif}

【配图方向】
{$imagePrompt}

生成要求：
1. 画面必须服务最终朋友圈文案的情绪和观点，不要只画泛泛教育场景。
2. 鲸贝英语是在线外教一对一服务，优先使用“孩子在家用平板/电脑和外教上课、妈妈在旁边轻松观察、书桌、晚饭后学习、微信内上课的便利感”等真实生活场景。
3. 如果文案主题是选择困难、抢课、换老师、没人跟进，画面要表达“从混乱选择到稳定学习”的确定性，不要画成机构海报。
4. 风格真实、干净、温暖、有生活感，适合朋友圈，不要夸张广告图。
5. 不要出现 Logo、二维码、水印、联系方式、品牌大字报；不要生成大段可读文字，避免乱码。
6. 不要表现承诺式效果，不要暗示包提分、包开口、包过考试。
7. 输出 1024x1024 方图，画面中心明确，手机端缩略图也能看懂。
PROMPT;
    }

    private function callYunwuXianyuRewrite(array $normalizedInput, array $workflowConfig): array
    {
        $model = (string) ($workflowConfig['model'] ?? config('center.workflow.yunwu.chat_model', 'gpt-5.5'));

        $chat = $this->callYunwuChatJson(
            XianyuRewritePrompt::messages($normalizedInput),
            $model,
            0.25
        );

        $output = $this->parseYunwuJsonContent((string) $chat['content']);
        foreach (['Script', 'StructureAnalysis'] as $key) {
            if (!isset($output[$key]) || trim((string) $output[$key]) === '') {
                throw new \RuntimeException('AI 生成结果不完整，请重试');
            }
        }

        return [
            'execute_id' => 'ai_'.str_replace('-', '', (string) \Illuminate\Support\Str::uuid()),
            'output_data' => [
                'Script' => (string) $output['Script'],
                'StructureAnalysis' => (string) $output['StructureAnalysis'],
                'ChangeNotes' => (string) ($output['ChangeNotes'] ?? ''),
                'ImagePrompt' => (string) ($output['ImagePrompt'] ?? ''),
                'ImageUrl' => '',
            ],
            'token_usage' => (int) ($chat['usage']['total_tokens'] ?? 0),
            'billing' => $chat['billing'] ?? [],
        ];
    }

    private function callYunwuWechatArticleGenerator(array $normalizedInput, array $workflowConfig): array
    {
        $model = (string) ($workflowConfig['model'] ?? config('center.workflow.yunwu.chat_model', 'gpt-5.5'));

        $chat = $this->callYunwuChatJson(
            WechatArticlePrompt::messages($normalizedInput),
            $model,
            0.45
        );

        $output = $this->parseYunwuJsonContent((string) $chat['content']);
        $articles = is_array($output['articles'] ?? null) ? array_values($output['articles']) : [];
        if ($articles === []) {
            throw new \RuntimeException('AI 生成结果不完整，请重试');
        }

        $theme = (string) ($normalizedInput['layout_theme'] ?? 'clean_wechat');
        $renderedArticles = [];
        $markdownParts = [];

        foreach ($articles as $index => $article) {
            if (!is_array($article)) {
                continue;
            }

            $title = trim((string) ($article['title'] ?? ''));
            $markdown = trim((string) ($article['markdown'] ?? ''));
            if ($title === '' || $markdown === '') {
                continue;
            }

            $article['slot'] = (string) ($article['slot'] ?? ($index === 0 ? '首篇' : '单篇'));
            $article['digest'] = (string) ($article['digest'] ?? '');
            $article['article_type'] = (string) ($article['article_type'] ?? ($normalizedInput['article_type'] ?? 'custom_rewrite'));
            $article['wechat_cover_idea'] = (string) ($article['wechat_cover_idea'] ?? '');
            $article['strategy_notes'] = (string) ($article['strategy_notes'] ?? '');

            $renderedArticles[] = [
                ...$article,
                'title' => $title,
                'markdown' => $markdown,
                'html' => $this->renderWechatArticleHtml($article, $theme),
            ];

            $markdownParts[] = '# '.$title."\n\n".$markdown;
        }

        if ($renderedArticles === []) {
            throw new \RuntimeException('AI 生成结果不完整，请重试');
        }

        $html = $this->wrapWechatArticleBundleHtml($renderedArticles, $theme);

        return [
            'execute_id' => 'ai_'.str_replace('-', '', (string) \Illuminate\Support\Str::uuid()),
            'output_data' => [
                'Title' => (string) ($renderedArticles[0]['title'] ?? ''),
                'Digest' => (string) ($renderedArticles[0]['digest'] ?? ''),
                'Markdown' => implode("\n\n---\n\n", $markdownParts),
                'Html' => $html,
                'Articles' => $renderedArticles,
                'TopicCandidates' => is_array($output['topic_candidates'] ?? null) ? array_values($output['topic_candidates']) : [],
                'StyleProfile' => (string) ($output['style_profile'] ?? ''),
                'RiskNotes' => is_array($output['risk_notes'] ?? null) ? array_values($output['risk_notes']) : [],
                'Theme' => $theme,
            ],
            'token_usage' => (int) ($chat['usage']['total_tokens'] ?? 0),
            'billing' => $chat['billing'] ?? [],
        ];
    }

    private function callYunwuXiaohongshuGenerator(array $normalizedInput, array $workflowConfig): array
    {
        $model = (string) ($workflowConfig['model'] ?? config('center.workflow.yunwu.chat_model', 'gpt-5.5'));
        $imageModel = (string) ($workflowConfig['image_model'] ?? config('center.workflow.yunwu.image_model', 'gpt-image-2'));

        $chat = $this->callYunwuChatJson(
            XiaohongshuContentPrompt::messages($normalizedInput),
            $model,
            0.45
        );

        $output = $this->parseYunwuJsonContent((string) $chat['content']);
        foreach (['Script', 'StructureAnalysis'] as $key) {
            if (!isset($output[$key]) || trim((string) $output[$key]) === '') {
                throw new \RuntimeException('AI 生成结果不完整，请重试');
            }
        }

        $imageUrl = '';
        $imagePrompt = trim((string) ($output['ImagePrompt'] ?? ''));
        $billings = [$chat['billing'] ?? []];
        if ($this->isTruthy($normalizedInput['is_need_image'] ?? false) && $imagePrompt !== '') {
            $image = $this->callYunwuImage($imagePrompt, $imageModel);
            $imageUrl = (string) ($image['url'] ?? '');
            $billings[] = $image['billing'] ?? [];
        }

        return [
            'execute_id' => 'ai_'.str_replace('-', '', (string) \Illuminate\Support\Str::uuid()),
            'output_data' => [
                'Script' => (string) $output['Script'],
                'StructureAnalysis' => (string) $output['StructureAnalysis'],
                'TitleOptions' => is_array($output['TitleOptions'] ?? null) ? $output['TitleOptions'] : [],
                'CoverTextOptions' => is_array($output['CoverTextOptions'] ?? null) ? $output['CoverTextOptions'] : [],
                'Tags' => is_array($output['Tags'] ?? null) ? $output['Tags'] : [],
                'CommentGuide' => (string) ($output['CommentGuide'] ?? ''),
                'PrivateMessageScript' => (string) ($output['PrivateMessageScript'] ?? ''),
                'ImagePlan' => is_array($output['ImagePlan'] ?? null) ? $output['ImagePlan'] : [],
                'ImagePrompt' => $imagePrompt,
                'ImageUrl' => $imageUrl,
            ],
            'token_usage' => (int) ($chat['usage']['total_tokens'] ?? 0),
            'billing' => $this->yunwuBilling()->combine($billings),
        ];
    }

    private function callYunwuImageWorkflow(array $normalizedInput, array $workflowConfig): array
    {
        $imageModel = (string) ($workflowConfig['image_model'] ?? config('center.workflow.yunwu.image_model', 'gpt-image-2'));
        $prompt = trim((string) ($normalizedInput['prompt'] ?? ''));
        if ($prompt === '') {
            throw new \RuntimeException('请输入图片生成需求');
        }

        $image = $this->callYunwuImage($prompt, $imageModel);
        $imageUrl = (string) ($image['url'] ?? '');
        if ($imageUrl === '') {
            throw new \RuntimeException('AI 图片生成结果不完整，请重试');
        }

        return [
            'execute_id' => 'ai_'.str_replace('-', '', (string) \Illuminate\Support\Str::uuid()),
            'output_data' => [
                'url' => $imageUrl,
                'output' => $imageUrl,
            ],
            'token_usage' => 0,
            'billing' => $image['billing'] ?? [],
        ];
    }

    private function callYunwuChatJson(array $messages, string $model, float $temperature = 0.3): array
    {
        $apiKey = $this->workflowApiKey(AiApiIntegration::CATEGORY_CHAT, (string) config('center.workflow.yunwu.api_key'));
        if ($apiKey === '') {
            throw new \RuntimeException('AI 服务暂未配置');
        }

        $endpoint = $this->workflowApiUrl(AiApiIntegration::CATEGORY_CHAT, '/chat/completions', (string) config('center.workflow.yunwu.base_url'));

        $response = $this->workflowChatRequest($apiKey)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->post($endpoint, [
                'model' => $model,
                'messages' => $messages,
                'temperature' => $temperature,
                'response_format' => ['type' => 'json_object'],
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException('AI 服务暂时不可用，请稍后重试');
        }

        $data = $response->json();

        return [
            'content' => (string) ($data['choices'][0]['message']['content'] ?? ''),
            'usage' => $data['usage'] ?? [],
            'billing' => $this->yunwuBilling()->chat($model, $data['usage'] ?? [], $data),
        ];
    }

    private function workflowChatRequest(string $apiKey): PendingRequest
    {
        $request = Http::connectTimeout((int) config('center.workflow.yunwu.connect_timeout', 20))
            ->timeout((int) config('center.workflow.yunwu.chat_timeout', 300))
            ->withToken($apiKey);

        $proxy = trim((string) config('ai_gateway.proxy', ''));
        if ($proxy !== '') {
            $request = $request->withOptions([
                'proxy' => $proxy,
                'curl' => [CURLOPT_NOPROXY => ''],
            ]);
        }

        return $request;
    }

    private function workflowFailureMessage(Throwable $exception): string
    {
        $message = strtolower($exception->getMessage());
        if (str_contains($message, 'timed out') || str_contains($message, 'connection')) {
            return 'AI 服务连接超时，请稍后重试；本次不会扣费。';
        }

        return 'AI 服务暂时繁忙，请稍后重试；本次不会扣费。';
    }

    private function callYunwuImage(string $prompt, string $model): ?array
    {
        $apiKey = $this->workflowApiKey(AiApiIntegration::CATEGORY_IMAGE, (string) config('center.workflow.yunwu.api_key'));
        if ($apiKey === '') {
            throw new \RuntimeException('AI 服务暂未配置');
        }

        $imageTimeout = max(60, (int) config('center.workflow.yunwu.image_timeout', 240));
        @set_time_limit(max(360, $imageTimeout + 120));
        $endpoint = $this->workflowApiUrl(AiApiIntegration::CATEGORY_IMAGE, '/images/generations', (string) config('center.workflow.yunwu.base_url'));

        $response = Http::connectTimeout((int) config('center.workflow.yunwu.connect_timeout', 20))
            ->timeout($imageTimeout)
            ->withToken($apiKey)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->post($endpoint, [
                'model' => $model,
                'prompt' => $prompt,
                'size' => '1024x1024',
                'n' => 1,
            ]);

        if (!$response->successful()) {
            Log::warning('AI image request failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;
        }

        $data = $response->json();
        $billing = $this->yunwuBilling()->image($model, is_array($data) ? $data : []);
        $item = $data['data'][0] ?? [];
        if (!empty($item['url'])) {
            return [
                'url' => (string) $item['url'],
                'billing' => $billing,
            ];
        }

        if (!empty($item['b64_json'])) {
            return [
                'url' => 'data:image/png;base64,'.(string) $item['b64_json'],
                'billing' => $billing,
            ];
        }

        return null;
    }

    private function wrapWechatArticleBundleHtml(array $articles, string $theme): string
    {
        $style = $this->wechatThemeStyle($theme);
        $html = array_map(fn ($article) => (string) ($article['html'] ?? ''), $articles);
        $divider = '<section style="height:1px;background:'.$style['line'].';margin:32px 0;"></section>';

        return '<section style="max-width:677px;margin:0 auto;padding:8px 0;color:'.$style['text'].';font-size:16px;line-height:1.85;">'
            .implode($divider, array_filter($html))
            .'</section>';
    }

    private function renderWechatArticleHtml(array $article, string $theme): string
    {
        $style = $this->wechatThemeStyle($theme);
        $slot = trim((string) ($article['slot'] ?? '单篇'));
        $title = trim((string) ($article['title'] ?? ''));
        $digest = trim((string) ($article['digest'] ?? ''));
        $markdown = trim((string) ($article['markdown'] ?? ''));

        $slotHtml = $slot !== ''
            ? '<section style="display:inline-block;border-radius:999px;background:'.$style['soft'].';color:'.$style['accent'].';font-size:13px;font-weight:700;padding:3px 12px;margin-bottom:12px;">'.$this->wechatEscape($slot).'</section>'
            : '';
        $digestHtml = $digest !== ''
            ? '<p style="margin:12px 0 0;color:'.$style['muted'].';font-size:14px;line-height:1.8;">'.$this->renderWechatInline($digest).'</p>'
            : '';

        return '<section style="padding:4px 0 2px;">'
            .$slotHtml
            .'<h1 style="margin:0;color:'.$style['title'].';font-size:24px;line-height:1.35;font-weight:800;letter-spacing:0;">'.$this->renderWechatInline($title).'</h1>'
            .$digestHtml
            .'<section style="height:3px;width:42px;background:'.$style['accent'].';border-radius:999px;margin:18px 0 22px;"></section>'
            .$this->renderWechatMarkdownBlocks($markdown, $style)
            .'</section>';
    }

    private function renderWechatMarkdownBlocks(string $markdown, array $style): string
    {
        $lines = preg_split('/\r?\n/', trim($markdown));
        $html = '';
        $paragraph = [];
        $listItems = [];

        $flushParagraph = function () use (&$html, &$paragraph, $style) {
            if ($paragraph === []) {
                return;
            }
            $text = trim(implode('<br>', array_map(fn ($line) => $this->renderWechatInline($line), $paragraph)));
            if ($text !== '') {
                $html .= '<p style="margin:0 0 16px;color:'.$style['text'].';font-size:16px;line-height:1.9;">'.$text.'</p>';
            }
            $paragraph = [];
        };

        $flushList = function () use (&$html, &$listItems, $style) {
            if ($listItems === []) {
                return;
            }
            $html .= '<ul style="margin:0 0 18px;padding-left:1.2em;color:'.$style['text'].';font-size:16px;line-height:1.9;">';
            foreach ($listItems as $item) {
                $html .= '<li style="margin:0 0 8px;">'.$this->renderWechatInline($item).'</li>';
            }
            $html .= '</ul>';
            $listItems = [];
        };

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);

            if ($line === '') {
                $flushParagraph();
                $flushList();
                continue;
            }

            if (preg_match('/^###\s+(.+)$/u', $line, $match)) {
                $flushParagraph();
                $flushList();
                $html .= '<h3 style="margin:24px 0 12px;color:'.$style['title'].';font-size:18px;line-height:1.5;font-weight:800;">'.$this->renderWechatInline($match[1]).'</h3>';
                continue;
            }

            if (preg_match('/^##\s+(.+)$/u', $line, $match)) {
                $flushParagraph();
                $flushList();
                $html .= '<h2 style="margin:28px 0 14px;padding-left:12px;border-left:4px solid '.$style['accent'].';color:'.$style['title'].';font-size:20px;line-height:1.45;font-weight:800;">'.$this->renderWechatInline($match[1]).'</h2>';
                continue;
            }

            if (preg_match('/^#\s+(.+)$/u', $line, $match)) {
                $flushParagraph();
                $flushList();
                $html .= '<h2 style="margin:26px 0 14px;color:'.$style['title'].';font-size:20px;line-height:1.45;font-weight:800;">'.$this->renderWechatInline($match[1]).'</h2>';
                continue;
            }

            if (preg_match('/^>\s*(.+)$/u', $line, $match)) {
                $flushParagraph();
                $flushList();
                $html .= '<blockquote style="margin:18px 0;padding:12px 14px;border-left:4px solid '.$style['accent'].';background:'.$style['soft'].';color:'.$style['muted'].';font-size:15px;line-height:1.85;">'.$this->renderWechatInline($match[1]).'</blockquote>';
                continue;
            }

            if (preg_match('/^[-*]\s+(.+)$/u', $line, $match)) {
                $flushParagraph();
                $listItems[] = $match[1];
                continue;
            }

            $flushList();
            $paragraph[] = $line;
        }

        $flushParagraph();
        $flushList();

        return $html;
    }

    private function renderWechatInline(string $text): string
    {
        $escaped = $this->wechatEscape($text);
        $escaped = preg_replace('/\*\*(.+?)\*\*/u', '<strong style="font-weight:800;">$1</strong>', $escaped);

        return $escaped;
    }

    private function wechatEscape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function wechatThemeStyle(string $theme): array
    {
        $themes = [
            'clean_wechat' => [
                'title' => '#0f172a',
                'text' => '#1f2937',
                'muted' => '#64748b',
                'accent' => '#2563eb',
                'soft' => '#eff6ff',
                'line' => '#e5e7eb',
            ],
            'warm_editorial' => [
                'title' => '#27272a',
                'text' => '#3f3f46',
                'muted' => '#71717a',
                'accent' => '#d97706',
                'soft' => '#fff7ed',
                'line' => '#fed7aa',
            ],
            'green_note' => [
                'title' => '#12352f',
                'text' => '#1f3d36',
                'muted' => '#52766d',
                'accent' => '#059669',
                'soft' => '#ecfdf5',
                'line' => '#bbf7d0',
            ],
            'bold_black' => [
                'title' => '#111827',
                'text' => '#1f2937',
                'muted' => '#6b7280',
                'accent' => '#111827',
                'soft' => '#f3f4f6',
                'line' => '#d1d5db',
            ],
            'blue_card' => [
                'title' => '#172554',
                'text' => '#1e3a5f',
                'muted' => '#55708f',
                'accent' => '#0ea5e9',
                'soft' => '#e0f2fe',
                'line' => '#bae6fd',
            ],
        ];

        return $themes[$theme] ?? $themes['clean_wechat'];
    }

    private function ensureSufficientBalance(User $user, array $workflowConfig, array $normalizedInput = []): ?\Illuminate\Http\JsonResponse
    {
        $wallet = $user->wallet()->firstOrCreate(['id' => $user->id]);
        $balance = (float) ($wallet->balance ?? 0);
        $minimumCharge = $this->yunwuBilling()->minimumChargeForWorkflow($workflowConfig, $normalizedInput);
        $baseFee = $minimumCharge;

        if ($balance <= 0) {
            return response()->json([
                'code' => 402,
                'msg' => '余额不足，充值功能开通中，请联系微信 colin2534 进行人工充值。',
            ], 402);
        }

        if ($minimumCharge > 0 && $balance < $minimumCharge) {
            return response()->json([
                'code' => 402,
                'msg' => "余额不足，本次需要 {$baseFee}，当前余额 {$balance}。请联系微信 colin2534 进行人工充值。",
            ], 402);
        }

        return null;
    }

    private function chargeWorkflowUsage(User $user, UserWorkflow $record, array $workflowConfig, array $billing): void
    {
        $finalCost = $this->workflowBillingCost($billing);
        if ($finalCost <= 0) {
            return;
        }

        DB::transaction(function () use ($user, $record, $workflowConfig, $billing, $finalCost) {
            (new UserActions())->walletChange(
                point_type: 'balance',
                user_id: (int) $user->id,
                type: false,
                price: $finalCost,
                detail: 'AI工作流消耗：'.($workflowConfig['name'] ?? $record->type),
                order_id: null,
                transaction_type: UserTransaction::TransactionType_workflow,
                transaction_data: [
                    'source' => 'ai_workflow',
                    'record_id' => (int) $record->id,
                    'workflow_type' => (string) $record->type,
                    'workflow_name' => $workflowConfig['name'] ?? null,
                    'billing' => $billing,
                ],
                transaction_at: Carbon::now()
            );

            $record->forceFill([
                'is_fixed_fee' => false,
                'fixed_fee_amount' => 0,
                'cost' => $finalCost,
            ])->save();
        });
    }

    private function markWorkflowPendingSettlement(UserWorkflow $record, array $billing): void
    {
        $record->forceFill([
            'status' => -2,
            'is_fixed_fee' => false,
            'fixed_fee_amount' => 0,
            'cost' => $this->workflowBillingCost($billing),
        ])->save();
    }

    private function settlePendingWorkflowIfPossible(UserWorkflow $workflow, array $workflowConfig): UserWorkflow
    {
        if ((int) $workflow->status !== -2) {
            return $workflow;
        }

        $pendingCost = round((float) ($workflow->cost ?? 0), 4);
        if ($pendingCost <= 0 || ! $workflow->user) {
            return $workflow;
        }

        try {
            DB::transaction(function () use ($workflow, $workflowConfig, $pendingCost) {
                $locked = UserWorkflow::where('id', $workflow->id)->lockForUpdate()->first();
                if (! $locked || (int) $locked->status !== -2) {
                    return;
                }

                (new UserActions())->walletChange(
                    point_type: 'balance',
                    user_id: (int) $locked->user_id,
                    type: false,
                    price: $pendingCost,
                    detail: 'AI工作流待结算扣费：'.($workflowConfig['name'] ?? $locked->type),
                    order_id: null,
                    transaction_type: UserTransaction::TransactionType_workflow,
                    transaction_data: [
                        'source' => 'ai_workflow_pending_settlement',
                        'record_id' => (int) $locked->id,
                        'workflow_type' => (string) $locked->type,
                        'workflow_name' => $workflowConfig['name'] ?? null,
                    ],
                    transaction_at: Carbon::now()
                );

                $locked->forceFill([
                    'status' => 2,
                    'is_fixed_fee' => false,
                    'fixed_fee_amount' => 0,
                    'cost' => $pendingCost,
                ])->save();
            });
        } catch (RunException) {
            return $workflow->fresh() ?: $workflow;
        }

        return $workflow->fresh() ?: $workflow;
    }

    private function workflowBillingCost(array $billing): float
    {
        return round((float) ($billing['billable_cost'] ?? 0), 4);
    }

    private function yunwuBilling(): YunwuBilling
    {
        return app(YunwuBilling::class);
    }

    private function workflowApiKey(string $category, string $fallback): string
    {
        $integration = $this->defaultApiIntegration($category);
        $apiKey = trim((string) ($integration?->api_key ?? ''));

        return $apiKey !== '' ? $apiKey : $fallback;
    }

    private function workflowApiUrl(string $category, string $fallbackPath, string $fallbackBaseUrl): string
    {
        $integration = $this->defaultApiIntegration($category);
        $baseUrl = trim((string) ($integration?->base_url ?? ''));
        if ($baseUrl === '') {
            $baseUrl = $fallbackBaseUrl;
        }

        $path = trim((string) ($integration?->endpoint_path ?? ''));
        if ($path === '') {
            $path = $fallbackPath;
        }

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }

    private function defaultApiIntegration(string $category): ?AiApiIntegration
    {
        try {
            return AiApiIntegration::defaultFor($category);
        } catch (Throwable) {
            return null;
        }
    }

    private function isTruthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }

    private function findRecentDuplicateWorkflow(int $userId, string $type, string $clientRequestId): ?UserWorkflow
    {
        if ($clientRequestId === '') {
            return null;
        }

        return UserWorkflow::where('user_id', $userId)
            ->where('type', $type)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->latest()
            ->take(20)
            ->get()
            ->first(function (UserWorkflow $workflow) use ($clientRequestId) {
                $input = $workflow->input_data;
                return is_array($input) && ($input['_client_request_id'] ?? null) === $clientRequestId;
            });
    }

    private function extractProductAssetRawInput(array $normalizedInput): string
    {
        $raw = $normalizedInput['user_raw_info'] ?? $normalizedInput['prompt'] ?? $normalizedInput;
        if (is_array($raw)) {
            return json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }

        $decoded = json_decode((string) $raw, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }

        return (string) $raw;
    }

    private function parseYunwuJsonContent(string $content): array
    {
        $cleaned = trim($content);
        $cleaned = preg_replace('/^```(?:json)?\s*/i', '', $cleaned);
        $cleaned = preg_replace('/\s*```$/', '', $cleaned);

        $decoded = json_decode($cleaned, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{.*\}/s', $cleaned, $matches)) {
            $decoded = json_decode($matches[0], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        throw new \RuntimeException('AI 生成结果格式异常，请重试');
    }

    private function buildStreamingWorkflowMessages(string $type, array $input, string $revisionInstruction = '', array $conversation = []): array
    {
        $basePayload = [
            '用户输入' => (string) ($input['prompt'] ?? ''),
            '转化目标' => (string) ($input['conversion_goal'] ?? ''),
            '产品全景信息' => (string) ($input['panorama'] ?? ''),
            '核心母题' => (string) ($input['motif'] ?? ''),
            '真人IP资产' => (string) ($input['real_ip_asset'] ?? '真人IP资产暂未配置，请优先使用产品资产，表达风格保持真人化、克制、可信。'),
            '27支点' => $this->streamPivotList(),
        ];

        $isRevision = $revisionInstruction !== '';
        $lastAssistant = '';
        for ($i = count($conversation) - 1; $i >= 0; $i--) {
            if (($conversation[$i]['role'] ?? '') === 'assistant') {
                $lastAssistant = (string) ($conversation[$i]['content'] ?? '');
                break;
            }
        }

        if ($type === 'public_domain_xianyu_rewrite') {
            $system = <<<'PROMPT'
你是“鲸贝闲鱼详情页运营改写助手”。你要把用户粘贴的闲鱼详情描述，结合产品资产和 27 支点，轻改成更容易引发咨询的详情文案。

规则：
1. 尊重原文事实，不得虚构价格、案例、名额、承诺、数据、资质。
2. 在原文基础上小幅补充和修改，优先优化开头、信任、价值、咨询动作。
3. 表达像真实卖家/服务方，不要像公众号、硬广或招商稿。
4. 选择最适合的 4-8 个支点，不必用全；策略分析必须写 #序号 支点名称。
5. 首次生成时输出两段：【可发布文案】和【策略分析】。
6. 用户要求微调时，优先只输出新版【可发布文案】；除非用户要求分析，否则不要展开长分析。
PROMPT;
        } else {
            $system = <<<'PROMPT'
你是“鲸贝朋友圈内容运营助手”。你要把用户输入的主题/灵感，结合产品资产、真人IP资产和 27 支点，生成像真人发的朋友圈文案。

规则：
1. 先判断主题事实，不要把咨询、疑问、观察误写成已经发生的结果。
2. 不强行挂载产品；强相关自然植入，弱相关只轻轻带过，不相关宁可不写产品。
3. 文案第一句必须是金句：有明确立场、有认知判断、有传播感，但不能写成空泛鸡汤。优先抓住具体折腾或具体恐惧，例如“最怕的不是没得挑，而是挑花眼后还要折腾”，但不要机械套句。
4. 第二句承接真实咨询、个人观察、现象或资产库里明确存在的案例线索；没有明确案例时，不得编造学员身份、家庭背景、结果和细节。
5. 朋友圈正文默认 140-220 字，复杂主题最多 260 字，最多 4 个短段；如果超过 260 字，必须主动删掉解释句。
6. 每条只解决一个问题：一个核心矛盾、一个判断、一个选择标准。不要写成完整科普文章。
7. 中间只解释一个核心矛盾，允许点出 1-2 个具体折腾点，例如抢课、频繁换老师、外教无资质、课后没人跟进、孩子只听热闹。
8. 结尾最多挂载 2-3 个产品承接点，优先收束成“确定性”：固定外教、免预约排课、微信内上课、督学跟进、高频25分钟，不能堆卖点。
9. 策略分析必须写调用支点，格式如 #05 预期打破、#09 核心痛点，并控制在 180 字以内。
10. 首次生成时输出两段：【朋友圈文案】和【策略分析】。
11. 用户要求微调时，优先只输出新版【朋友圈文案】；除非用户要求分析，否则不要展开长分析。
PROMPT;
        }

        $system .= "\n\n".HumanizerPrompt::textLayer($type === 'public_domain_xianyu_rewrite' ? 'xianyu' : 'moments');

        $userContent = $isRevision
            ? [
                '修改要求' => $revisionInstruction,
                '上一版内容' => $lastAssistant,
                '原始输入和资产' => $basePayload,
            ]
            : $basePayload;

        return [
            ['role' => 'system', 'content' => $system],
            [
                'role' => 'user',
                'content' => json_encode($userContent, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            ],
        ];
    }

    private function streamPivotList(): array
    {
        return [
            '#01 平台偏好', '#02 用户心智', '#03 获客路径',
            '#04 价值承诺', '#05 预期打破', '#06 情绪共鸣',
            '#07 静态画像', '#08 动态场景', '#09 核心痛点',
            '#10 身份定位', '#11 价值主张', '#12 人格魅力',
            '#13 显性价值', '#14 隐性价值', '#15 情绪价值',
            '#16 权威背书', '#17 案例背书', '#18 自我背书',
            '#19 赛道卡位', '#20 优势组合', '#21 心智锚点',
            '#22 产品梯度', '#23 价值锚点', '#24 交付模式',
            '#25 明确指令', '#26 稀缺紧迫', '#27 风险承诺',
        ];
    }

    private function streamYunwuChatText(array $messages, string $model, callable $onDelta, array &$usage = []): void
    {
        $apiKey = $this->workflowApiKey(AiApiIntegration::CATEGORY_CHAT, (string) config('center.workflow.yunwu.api_key'));
        if ($apiKey === '') {
            throw new \RuntimeException('AI 服务暂未配置');
        }

        $client = new \GuzzleHttp\Client([
            'connect_timeout' => (int) config('center.workflow.yunwu.connect_timeout', 20),
            'timeout' => (int) config('center.workflow.yunwu.chat_timeout', 300),
        ]);

        $endpoint = $this->workflowApiUrl(AiApiIntegration::CATEGORY_CHAT, '/chat/completions', (string) config('center.workflow.yunwu.base_url'));

        $response = $client->post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer '.$apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'text/event-stream',
            ],
            'json' => [
                'model' => $model,
                'messages' => $messages,
                'temperature' => 0.45,
                'stream' => true,
                'stream_options' => ['include_usage' => true],
            ],
            'stream' => true,
        ]);

        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            throw new \RuntimeException('AI 服务暂时不可用，请稍后重试');
        }

        $body = $response->getBody();
        $buffer = '';
        while (!$body->eof()) {
            $buffer .= $body->read(1024);
            while (($pos = strpos($buffer, "\n\n")) !== false) {
                $event = substr($buffer, 0, $pos);
                $buffer = substr($buffer, $pos + 2);
                $this->handleUpstreamStreamEvent($event, $onDelta, $usage);
            }
        }

        if (trim($buffer) !== '') {
            $this->handleUpstreamStreamEvent($buffer, $onDelta, $usage);
        }
    }

    private function handleUpstreamStreamEvent(string $event, callable $onDelta, array &$usage): void
    {
        $lines = preg_split('/\r?\n/', trim($event));
        foreach ($lines as $line) {
            if (!str_starts_with($line, 'data:')) {
                continue;
            }

            $payload = trim(substr($line, 5));
            if ($payload === '' || $payload === '[DONE]') {
                continue;
            }

            $json = json_decode($payload, true);
            if (!is_array($json)) {
                continue;
            }

            $delta = (string) data_get($json, 'choices.0.delta.content', '');
            if ($delta !== '') {
                $onDelta($delta);
            }

            $eventUsage = data_get($json, 'usage');
            if (is_array($eventUsage)) {
                $usage = $eventUsage;
            }
        }
    }

    private function emitSse(string $event, array $payload): void
    {
        echo 'event: '.$event."\n";
        echo 'data: '.json_encode($payload, JSON_UNESCAPED_UNICODE)."\n\n";
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        flush();
    }

    private function resolveProductAssets(User $user, array $input): ?array
    {
        $projectId = (string) ($input['project'] ?? '');
        $project = $projectId !== '' ? config("center.projects.{$projectId}") : null;

        if (is_array($project) && !empty($project['panorama']) && !empty($project['motif'])) {
            return [
                'panorama' => (string) $project['panorama'],
                'motif' => (string) $project['motif'],
            ];
        }

        $personalInfos = \App\Models\UserPersonalInfo::where('user_id', $user->id)->get();
        $panorama = $personalInfos->where('type', '全景信息')->first();
        $motif = $personalInfos->where('type', '核心母题')->first();

        if (!$panorama || !$motif) {
            return null;
        }

        return [
            'panorama' => (string) $panorama->content,
            'motif' => (string) $motif->content,
        ];
    }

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

        foreach (['project'] as $controlField) {
            if (isset($inputData[$controlField])) {
                $normalized[$controlField] = $inputData[$controlField];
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
        $query = UserTransaction::query()
            ->where('user_id', $user->id)
            ->where('type', false)
            ->where('point_type', 'balance');

        $startDate = trim((string) $request->query('start_date', ''));
        $endDate = trim((string) $request->query('end_date', ''));
        if ($startDate !== '') {
            $query->where('transaction_at', '>=', Carbon::parse($startDate)->startOfDay());
        }
        if ($endDate !== '') {
            $query->where('transaction_at', '<=', Carbon::parse($endDate)->endOfDay());
        }
        $total = $query->count();

        // 物理分页查询
        $records = (clone $query)
            ->with('order')
            ->orderByDesc('transaction_at')
            ->orderByDesc('id')
            ->skip($offset)
            ->take($perPage)
            ->get();

        $items = $records->map(function (UserTransaction $item) {
            $data = is_array($item->transaction_data) ? $item->transaction_data : [];
            $sourceLabel = $this->consumptionSourceLabel($item, $data);
            $orderNo = $item->order?->out_trade_no
                ?? ($data['out_trade_no'] ?? $data['order_no'] ?? null);
            $executeId = $data['execute_id']
                ?? $data['workflow_execute_id']
                ?? $data['task_id']
                ?? $data['client_business_id']
                ?? null;
            $referenceNo = $orderNo
                ?: ($executeId ?: ('TX'.$item->id));

            return [
                'id' => $item->id,
                'record_kind' => 'consumption',
                'transaction_id' => $item->id,
                'order_id' => $item->order_id,
                'order_no' => $orderNo,
                'execute_id' => $executeId,
                'reference_no' => $referenceNo,
                'model_name' => $sourceLabel,
                'source_label' => $sourceLabel,
                'detail' => (string) $item->detail,
                'source' => (string) ($data['source'] ?? ''),
                'request_type' => (string) ($data['request_type'] ?? ''),
                'workflow_type' => (string) ($data['workflow_type'] ?? ''),
                'model' => (string) ($data['model'] ?? ''),
                'status' => 2,
                'amount' => (float) $item->price,
                'cost' => (float) $item->price,
                'time' => ($item->transaction_at ?? $item->created_at)->format(DATE_W3C),
            ];

            /* Legacy workflow-list mapping retained below only until the next cleanup pass.
            $config = $workflowConfigs[$item->type] ?? [];
            if ((int) $item->status === -2) {
                $item = $this->settlePendingWorkflowIfPossible($item, is_array($config) ? $config : []);
            }

            $modelName = $config['name'] ?? '未知工具';
            // 直接使用数据库中存储的 cost 字段
            $cost = $item->cost ?? 0;
            // 如果 cost 为 0，后备使用基础费用配置
            return [
                'id'         => $item->id,
                'model_name' => $modelName,
                'status'     => (int)$item->status,
                'cost'       => $cost,
                'time'       => $item->created_at->format(DATE_W3C),
            ];
            */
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
    private function consumptionSourceLabel(UserTransaction $transaction, array $data): string
    {
        $source = (string) ($data['source'] ?? '');
        $requestType = (string) ($data['request_type'] ?? '');
        $endpoint = (string) ($data['endpoint'] ?? '');

        if ($source === 'animated_storybook_video') {
            return '动画绘本视频';
        }

        if ($source === 'voice_clone') {
            return (string) ($data['billing_type'] ?? '') === 'create_voice' ? '音色克隆' : '语音合成';
        }

        if ($source === 'animated_storybook_plan') {
            return '动画绘本 AI 脚本拆解';
        }

        if ($source === 'ai_gateway') {
            if ($requestType === 'image_generation') {
                return '图片生成';
            }

            if ($requestType === 'chat' || str_contains($endpoint, 'chat')) {
                return 'AI 对话';
            }

            return 'AI 模型调用';
        }

        if ($transaction->transaction_type === UserTransaction::TransactionType_workflow) {
            return '工作流生成';
        }

        return '余额消费';
    }

    public function show(Request $request, $id)
    {
        // 1. 严格限制只能看自己的记录
        $record = \App\Models\UserWorkflow::where('user_id', $request->user()->id)->findOrFail($id);

        // 2. 读取配置，方便前端知道该用哪个 Output 组件渲染
        $config = config('center.workflow.' . $record->type);
        $record = $this->settlePendingWorkflowIfPossible($record, is_array($config) ? $config : []);

        return response()->json([
            'code' => 200,
            'data' => [
                'id' => $record->id,
                'type' => $record->type,
                'status' => $record->status,
                'input_data' => $record->input_data,   // 用户的提示词
                'output_data' => (int) $record->status === -2 ? null : $record->output_data, // AI 生成的结果
                // 把配置里的核心字段也传给前端
                'category' => $config['category'] ?? 'uncategorized',
                'output_component' => $config['output_component'] ?? null,
                'name' => $config['name'] ?? '未知工具',
            ]
        ]);
    }

    /**
     * 余额充值 - 创建充值订单
     */
    public function recharge(Request $request)
    {
        return response()->json([
            'code' => 403,
            'msg' => '充值功能开通中，请联系微信 colin2534 进行人工充值。',
        ]);

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
        ], [
            'amount.required' => '请输入充值金额',
            'amount.numeric' => '充值金额必须是数字',
            'amount.min' => '充值金额最小为 0.01 元',
        ]);

        $user = $request->user('web');
        $amount = $validated['amount'];

        // 创建订单
        try {
            $order = \App\Services\OrderAction::create(
                user: $user,
                order_price: $amount,
                detail: "余额充值 {$amount} 元",
                goods_type: \App\Models\Order::goods_workflow,
                goods_id: 0,
                goods_data: [
                    'balance' => $amount,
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
                    'balance' => $amount,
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
