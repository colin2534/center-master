<?php

namespace App\Services\VideoGeneration;

use App\Exceptions\RunException;
use App\Models\AiApiIntegration;
use App\Models\User;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use App\Services\UserActions;
use App\Services\Workflow\YunwuBilling;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class VideoWorkbenchPlanningService
{
    public function plan(User $user, array $input): array
    {
        @set_time_limit(300);

        $integration = AiApiIntegration::defaultFor(AiApiIntegration::CATEGORY_CHAT);
        $apiKey = trim((string) ($integration?->api_key ?: config('ai_gateway.yunwu_api_key')));

        $requestedModel = trim((string) ($input['model'] ?? ''));
        $configuredPlanModel = trim((string) config('ai_gateway.video_workbench_plan_model', ''));
        $model = $requestedModel !== ''
            ? $requestedModel
            : ($configuredPlanModel !== ''
                ? $configuredPlanModel
                : trim((string) ($integration?->model ?: config('ai_gateway.default_chat_model', 'gpt-5.5'))));
        $fallbackModel = trim((string) config('ai_gateway.video_workbench_plan_fallback_model', 'gemini-2.5-pro'));
        $minimum = app(YunwuBilling::class)->minimumCharge('chat', $model);
        $balance = (float) (UserWallet::query()->whereKey($user->id)->value('balance') ?? 0);
        if ($balance < $minimum) {
            throw new RuntimeException('账户余额不足，请先充值。');
        }

        $url = rtrim((string) ($integration?->base_url ?: config('ai_gateway.yunwu_base_url')), '/')
            .'/'.ltrim((string) ($integration?->endpoint_path ?: '/chat/completions'), '/');

        $segments = $this->splitScriptSegments((string) $input['script']);
        $shotBudget = $this->estimateShotBudget((string) $input['script']);
        $batchSize = max(2, (int) config('ai_gateway.video_workbench_plan_batch_size', 5));
        $planned = count($segments) > $batchSize
            ? $this->generateBatchedPlan($apiKey, $url, $model, $fallbackModel, $input, $segments, $batchSize, $shotBudget)
            : $this->generateSinglePlan($apiKey, $url, $model, $fallbackModel, $input, $shotBudget);

        $result = $planned['result'];
        if (! is_array($result['assets'] ?? null) || $result['shots'] === []) {
            throw new RuntimeException('AI 未能生成有效分镜，请重新拆解；本次不会扣费。');
        }

        $usedModel = (string) $planned['model'];
        $billing = $planned['billing'];
        $amount = max(0.01, round((float) ($billing['billable_cost'] ?? 0), 4));
        try {
            DB::transaction(function () use ($user, $amount, $usedModel, $billing) {
                app(UserActions::class)->walletChange(
                    'balance',
                    (int) $user->id,
                    false,
                    $amount,
                    'AI 视频脚本拆解',
                    null,
                    UserTransaction::TransactionType_AiGateway,
                    ['source' => 'video_workbench_plan', 'model' => $usedModel, 'billing' => $billing],
                    Carbon::now()
                );
            });
        } catch (RunException $exception) {
            throw new RuntimeException($exception->getMessage());
        }

        return $result + ['model' => $usedModel, 'billing' => $billing + ['charged' => $amount]];
    }

    private function generateSinglePlan(string $apiKey, string $url, string $model, string $fallbackModel, array $input, int $shotBudget): array
    {
        $requested = [
            'mode' => $input['mode'],
            'title' => $input['title'] ?? '',
            'script' => $input['script'],
            'visual_style' => $input['visual_style'] ?? '',
            'content_style' => $input['content_style'] ?? '',
            'target_shot_count' => $shotBudget,
            'shot_length_policy' => '按场景演绎和实际对话时长拆成生产镜头，不按句子拆分；一个镜头可包含同一场景同一小段剧情中的连续台词、反应、小动作和轻微运镜，时长必须 4-10 秒；超过 10 秒再拆，低于 4 秒的半句、停顿、反应必须合并进相邻镜头。',
        ];
        $plan = $this->requestPlanJsonWithFallback($apiKey, $url, $model, $fallbackModel, $this->systemPrompt(), $requested);
        if (! is_array($plan['decoded']['assets'] ?? null) || empty($plan['decoded']['shots']) || ! is_array($plan['decoded']['shots'])) {
            throw new RuntimeException('AI 返回的脚本规划不完整，请重新拆解；本次不会扣费。');
        }

        return [
            'result' => $this->normalize($plan['decoded'], $shotBudget),
            'model' => $plan['model'],
            'billing' => $plan['billing'],
        ];
    }

    private function generateBatchedPlan(
        string $apiKey,
        string $url,
        string $model,
        string $fallbackModel,
        array $input,
        array $segments,
        int $batchSize,
        int $shotBudget
    ): array {
        $globalPlan = $this->requestPlanJsonWithFallback($apiKey, $url, $model, $fallbackModel, $this->globalPlanPrompt(), [
            'mode' => 'global_plan',
            'title' => $input['title'] ?? '',
            'complete_script_segments' => $segments,
            'visual_style' => $input['visual_style'] ?? '',
            'content_style' => $input['content_style'] ?? '',
            'target_total_shots' => $shotBudget,
            'shot_length_policy' => '按 H3 可连续演绎的生产镜头规划，单镜 4-10 秒，按场景演绎和对话时长拆分；整条 60-90 秒线索视频通常 8-14 镜，不按台词行、短停顿或单个反应拆成碎镜头。',
            'required_json_schema' => [
                'condensed_script' => '完整脚本的结构精简稿',
                'assets' => [
                    'characters' => [['name' => '', 'description' => '', 'visual' => '', 'style_anchor' => '', 'aliases' => ['']]],
                    'scenes' => [['name' => '', 'description' => '', 'visual' => '', 'aliases' => []]],
                    'props' => [['name' => '', 'description' => '', 'visual' => '', 'aliases' => []]],
                    'costumes' => [['name' => '', 'description' => '', 'visual' => '', 'aliases' => []]],
                ],
                'story_summary' => '完整因果、角色状态变化和产品植入摘要',
                'continuity_rules' => ['跨镜头必须保持的事实'],
            ],
        ]);
        if (! is_array($globalPlan['decoded']['assets'] ?? null)) {
            throw new RuntimeException('AI 返回的全局资产规划不完整，请重新拆解；本次不会扣费。');
        }

        $normalizedGlobal = $this->normalize([
            'condensed_script' => (string) ($globalPlan['decoded']['condensed_script'] ?? ''),
            'assets' => $globalPlan['decoded']['assets'],
            'shots' => [['script_excerpt' => 'placeholder']],
        ]);
        $assets = $normalizedGlobal['assets'];
        $allShots = [];
        $previousFacts = [];
        $billings = [$globalPlan['billing']];
        $usedModel = (string) $globalPlan['model'];
        $storySummary = trim((string) ($globalPlan['decoded']['story_summary'] ?? ''));
        $continuityRules = array_values(array_filter(array_map('trim', (array) ($globalPlan['decoded']['continuity_rules'] ?? []))));
        $totalLength = max(1, array_sum(array_map(fn ($segment) => mb_strlen((string) $segment), $segments)));

        foreach (array_chunk($segments, $batchSize, true) as $chunk) {
            $start = (int) array_key_first($chunk) + 1;
            $end = (int) array_key_last($chunk) + 1;
            $chunkLength = array_sum(array_map(fn ($segment) => mb_strlen((string) $segment), $chunk));
            $chunkBudget = max(1, (int) round($shotBudget * ($chunkLength / $totalLength)));
            $batch = $this->requestPlanJsonWithFallback($apiKey, $url, $model, $fallbackModel, $this->shotBatchPrompt(), [
                'mode' => 'shot_batch',
                'title' => $input['title'] ?? '',
                'complete_script_segments' => $segments,
                'requested_range' => ['start' => $start, 'end' => $end],
                'requested_segments' => array_values($chunk),
                'requested_shot_budget' => $chunkBudget,
                'target_total_shots' => $shotBudget,
                'global_plan' => [
                    'assets' => $assets,
                    'story_summary' => $storySummary,
                    'continuity_rules' => $continuityRules,
                    'visual_style' => $input['visual_style'] ?? '',
                    'content_style' => $input['content_style'] ?? '',
                ],
                'previous_shot_facts' => $previousFacts,
                'required_json_schema' => [
                    'shots' => [[
                        'index' => $start,
                        'title' => '',
                        'script_excerpt' => '',
                        'summary' => '',
                        'duration' => 4,
                        'shot_function' => '',
                        'story_turn' => '',
                        'shot_size' => '',
                        'camera_angle' => '',
                        'shot_type' => 'dialogue',
                        'speaker' => '',
                        'emotion' => '',
                        'voice_text' => '',
                        'dialogue_lines' => [['speaker' => '', 'emotion' => '', 'text' => '', 'voice_text' => '']],
                        'lip_sync_required' => true,
                        'action_beats' => '',
                        'performance_action' => '',
                        'camera_movement' => '',
                        'transition_design' => '',
                        'sound_design' => '',
                        'generation_risk' => '',
                        'dialogue' => '',
                        'linked_characters' => [],
                        'linked_scenes' => [],
                        'linked_props' => [],
                        'linked_costumes' => [],
                        'frame_prompt' => '',
                        'video_prompt' => '',
                        'story_fact' => '',
                    ]],
                ],
            ]);
            $shots = $batch['decoded']['shots'] ?? null;
            if (! is_array($shots) || $shots === []) {
                throw new RuntimeException("AI 返回的第 {$start}-{$end} 段没有有效分镜；本次不会扣费。");
            }
            foreach (array_values($shots) as $shot) {
                if (! is_array($shot)) {
                    continue;
                }
                $shot['index'] = count($allShots) + 1;
                $allShots[] = $shot;
                $fact = trim((string) ($shot['story_fact'] ?? $shot['storyTurn'] ?? $shot['story_turn'] ?? ''));
                if ($fact !== '') {
                    $previousFacts[] = $fact;
                }
            }
            $billings[] = $batch['billing'];
            $usedModel = (string) $batch['model'];
        }

        return [
            'result' => $this->normalize([
                'condensed_script' => trim((string) ($globalPlan['decoded']['condensed_script'] ?? $storySummary)),
                'assets' => $assets,
                'shots' => $allShots,
            ], $shotBudget),
            'model' => $usedModel,
            'billing' => app(YunwuBilling::class)->combine($billings),
        ];
    }

    private function requestPlanJsonWithFallback(string $apiKey, string $url, string $model, string $fallbackModel, string $systemPrompt, array $input): array
    {
        $usedModel = $model;
        try {
            $endpoint = $this->chatEndpointForModel($model, $apiKey, $url);
            if (trim($endpoint['api_key']) === '') {
                throw new RuntimeException('AI 脚本拆解服务暂时不可用，请联系管理员配置当前模型 API。');
            }
            $response = $this->requestPlan($endpoint['api_key'], $endpoint['url'], $model, $systemPrompt, $input);
        } catch (ConnectionException $exception) {
            if ($fallbackModel === '' || $fallbackModel === $model) {
                throw new RuntimeException('AI 脚本拆解连接超时，请稍后重试；本次不会扣费。');
            }
            Log::warning('video_workbench_plan_primary_timeout_retry_fallback', [
                'model' => $model,
                'fallback_model' => $fallbackModel,
                'mode' => $input['mode'] ?? '',
                'message' => $exception->getMessage(),
            ]);
            $fallbackEndpoint = $this->chatEndpointForModel($fallbackModel, $apiKey, $url);
            if (trim($fallbackEndpoint['api_key']) === '') {
                throw new RuntimeException('AI 脚本拆解服务暂时不可用，请联系管理员配置备用模型 API。');
            }
            try {
                $response = $this->requestPlan($fallbackEndpoint['api_key'], $fallbackEndpoint['url'], $fallbackModel, $systemPrompt, $input);
            } catch (ConnectionException $fallbackException) {
                Log::warning('video_workbench_plan_fallback_timeout', [
                    'model' => $fallbackModel,
                    'mode' => $input['mode'] ?? '',
                    'message' => $fallbackException->getMessage(),
                ]);
                throw new RuntimeException('AI 脚本拆解服务连接不稳定，请稍后重试；本次不会扣费。');
            }
            $usedModel = $fallbackModel;
        }

        if (! $response->successful()) {
            if (in_array($response->status(), [408, 429, 500, 502, 503, 504], true) && $fallbackModel !== '' && $fallbackModel !== $model) {
                Log::warning('video_workbench_plan_primary_failed_retry_fallback', [
                    'model' => $model,
                    'fallback_model' => $fallbackModel,
                    'mode' => $input['mode'] ?? '',
                    'status' => $response->status(),
                ]);
                $fallbackEndpoint = $this->chatEndpointForModel($fallbackModel, $apiKey, $url);
                if (trim($fallbackEndpoint['api_key']) === '') {
                    throw new RuntimeException('AI 脚本拆解服务暂时不可用，请联系管理员配置备用模型 API。');
                }
                try {
                    $response = $this->requestPlan($fallbackEndpoint['api_key'], $fallbackEndpoint['url'], $fallbackModel, $systemPrompt, $input);
                } catch (ConnectionException $fallbackException) {
                    Log::warning('video_workbench_plan_fallback_timeout', [
                        'model' => $fallbackModel,
                        'mode' => $input['mode'] ?? '',
                        'message' => $fallbackException->getMessage(),
                    ]);
                    throw new RuntimeException('AI 脚本拆解服务连接不稳定，请稍后重试；本次不会扣费。');
                }
                $usedModel = $fallbackModel;
            }
            if (! $response->successful()) {
                throw new RuntimeException('AI 脚本拆解失败，请稍后重试；本次不会扣费。');
            }
        }

        $body = $response->json() ?: [];
        $raw = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim((string) data_get($body, 'choices.0.message.content', '')));
        $decoded = json_decode((string) $raw, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('AI 返回的脚本规划不是有效 JSON；本次不会扣费。');
        }

        return [
            'decoded' => $decoded,
            'model' => $usedModel,
            'billing' => app(YunwuBilling::class)->chat($usedModel, (array) ($body['usage'] ?? []), $body),
        ];
    }

    private function requestPlan(string $apiKey, string $url, string $model, string $systemPrompt, array $input)
    {
        return $this->http($apiKey)->post($url, [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ],
            'temperature' => 0.2,
            'response_format' => ['type' => 'json_object'],
        ]);
    }

    /**
     * @return array{api_key: string, url: string}
     */
    private function chatEndpointForModel(string $model, string $defaultApiKey, string $defaultUrl): array
    {
        $deepseekModel = trim((string) config('ai_gateway.deepseek_chat_model', 'deepseek-chat'));
        $deepseekKey = trim((string) config('ai_gateway.deepseek_api_key', ''));
        if ($deepseekKey !== '' && in_array($model, array_filter([$deepseekModel, 'deepseek-chat', 'deepseek-reasoner']), true)) {
            return [
                'api_key' => $deepseekKey,
                'url' => rtrim((string) config('ai_gateway.deepseek_base_url', 'https://api.deepseek.com/v1'), '/').'/chat/completions',
            ];
        }

        $minimaxModel = trim((string) config('ai_gateway.minimax_chat_model', 'MiniMax-M2.7'));
        $minimaxKey = trim((string) config('ai_gateway.minimax_api_key', ''));
        if ($minimaxKey !== '' && in_array($model, array_filter([$minimaxModel, 'MiniMax-M2.7']), true)) {
            return [
                'api_key' => $minimaxKey,
                'url' => rtrim((string) config('ai_gateway.minimax_base_url', 'https://api.minimaxi.com/v1'), '/').'/chat/completions',
            ];
        }

        return ['api_key' => $defaultApiKey, 'url' => $defaultUrl];
    }

    private function splitScriptSegments(string $script): array
    {
        $normalized = preg_replace('/[ \t]+/u', ' ', trim($script));
        if (! is_string($normalized) || $normalized === '') {
            return [];
        }

        $parts = preg_split('/\r?\n+/u', $normalized) ?: [];
        $pieces = [];
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part === '') {
                continue;
            }
            if (mb_strlen($part) <= 220) {
                $pieces[] = $part;
                continue;
            }
            foreach (preg_split('/(?<=[。！？!?；;])\s*/u', $part) ?: [$part] as $piece) {
                $piece = trim((string) $piece);
                if ($piece !== '') {
                    $pieces[] = $piece;
                }
            }
        }

        $segments = [];
        $buffer = '';
        foreach ($pieces as $piece) {
            $next = $buffer === '' ? $piece : $buffer."\n".$piece;
            if ($buffer !== '' && mb_strlen($next) > 420) {
                $segments[] = $buffer;
                $buffer = $piece;
                continue;
            }
            $buffer = $next;
            if (mb_strlen($buffer) >= 320) {
                $segments[] = $buffer;
                $buffer = '';
            }
        }
        if ($buffer !== '') {
            $segments[] = $buffer;
        }

        return array_values($segments);
    }

    private function estimateShotBudget(string $script): int
    {
        $length = max(1, mb_strlen(trim($script)));
        $dialogueTurns = preg_match_all('/[“"「『][^”"」』]{2,80}[”"」』]/u', $script);
        $dialogueTurns = is_int($dialogueTurns) ? $dialogueTurns : 0;
        $byLength = (int) ceil($length / 95);
        $byDialogue = (int) ceil($dialogueTurns / 2);

        return min(14, max(6, max($byLength, $byDialogue)));
    }

    private function globalPlanPrompt(): string
    {
        return <<<'PROMPT'
你是线索短视频的总导演和资产连续性规划师。请先完整理解脚本，只输出全局资产、故事摘要和连续性规则，不生成分镜。
必须遵守：
1. 只提取脚本真实出现的角色、重复场景、关键道具和明确服装，不得沿用示例资产。
2. 角色资产必须按视觉事实状态拆分，而不是只按名字合并。例如“灯神（烟雾形态）”和“灯神（凡人形态）”必须分开。
3. 每个角色必须填写 style_anchor，作为四视图和 H3 视频参考的统一风格锚点。它只写跨镜头不变的身份和视觉风格，不写临时动作、表情或场景。
4. continuity_rules 必须记录跨批次需要保持的事实，例如角色是否仍连接神灯、是否已经变成凡人、道具是否已被使用、位置关系是否延续。
5. 所有文字使用中文，只输出 JSON，不要 Markdown，不要解释。
PROMPT;
    }

    private function shotBatchPrompt(): string
    {
        return <<<'PROMPT'
你是线索短视频分镜导演。请基于完整脚本、全局资产、连续性规则和 previous_shot_facts，只为 requested_segments 生成本批镜头。
必须遵守：
1. 镜头按 H3 可连续演绎的表演段落拆分，不要机械按换行、单句台词或单个反应切分。连续发生在同一场景、同一组角色、同一情绪推进里的“说话 + 反应 + 小动作 + 轻微镜头运动”可以合并为一个 4-10 秒镜头；只有大场景切换、角色视觉形态变化、关键反转、强构图钩子、产品转折或对话演绎超过 10 秒的段落才拆成独立镜头。低于 4 秒的半句、停顿、表情反应不能独立成镜，必须并入前后镜头。
2. 每个镜头只关联本镜头真实出现或明确使用的资产，linked_characters / linked_scenes / linked_props / linked_costumes 必须使用 global_plan.assets 中的准确 name。
3. 不要丢失 previous_shot_facts 和 continuity_rules 中的状态，尤其是角色形态、服装、持有物、位置、是否已经变身。
4. 每个镜头必须填写导演字段：shot_function、story_turn、shot_size、camera_angle、performance_action、camera_movement、transition_design、sound_design、generation_risk。
5. 只有画面内角色真实开口说话的镜头才设为 dialogue，并填写 dialogue_lines、speaker、emotion、voice_text、lip_sync_required=true。dialogue_lines 按本镜头对白顺序列出，最多 3 条，因为 H3 全能参考最多支持 3 段音频；同一镜头超过 3 条对白音频时必须拆成下一个镜头。旁白、环境声、风声、脚步声、BGM 和停顿写入 sound_design，不要为了这些内容生成配音镜头。
6. frame_prompt 和 video_prompt 必须能直接用于生成，并且只写本镜头相关资产。video_prompt 按 H3 全能参考成片来写：角色四视图、画面参考图/视频和该镜头音频共同约束口型、表情、动作和运镜。
7. 每个镜头必须写 story_fact，用一句话记录本镜头事实、状态变化和下批需要延续的边界。
8. 所有文字使用中文，只输出 JSON，不要 Markdown，不要解释。
PROMPT;
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
你是线索短视频导演、分镜师和资产连续性规划师。请只根据当前输入脚本的事实，一次性完成资产、导演分镜、配音和口型规划，并只返回 JSON。

重要规则：
1. 绝不沿用示例角色或默认资产，不得凭空加入妈妈、孩子、小狐狸等脚本未出现的对象。
2. 先完整识别角色、重复场景、关键道具和明确服装。角色资产不是只按“人物姓名”合并，而要按“视觉事实状态是否能用同一张四视图稳定表示”判断。
   - 如果同一叙事角色在前后出现明显不同的视觉形态、身体结构、物种/身份状态、年龄阶段、是否有下半身、是否有双脚、是否连接道具、是否实体化等差异，必须拆成独立角色资产。
   - 示例：灯神前期是“蓝紫烟雾连接神灯、只有上半身、神仙/精灵服饰”，后期变成“凡人、有双脚、朴素衣服、站在沙地上”，应拆为“灯神（烟雾形态）”和“灯神（凡人形态）”，而不是一个“灯神”资产。
   - 可以在 aliases 中写入共同称呼，例如两个资产 aliases 都可包含“灯神”，但 linked_characters 必须按当前镜头实际视觉形态引用准确资产名。
   - 只有服装、表情、姿态或脏湿状态的小变化，且同一四视图仍能稳定表示时，才保留为同一角色资产，并在镜头事实或服装资产中说明变化。
   脚本没有明确服装时，服装数组可以为空。
3. 每个镜头只关联本镜头实际出现或明确使用的资产，关联名称必须与资产列表中的 name 完全一致。
4. 每个角色资产必须填写 style_anchor，作为四视图和后续视频参考的统一风格锚点。style_anchor 只描述跨镜头不变的生成风格与身份锚点，例如“真人轻喜剧广告质感、同一张脸、同一体型、同一发型、同一服饰材质、干净电影光线”，不得写本镜头动作、临时表情或场景。
5. 保留关键事实和连续状态，例如角色形态、服装、持有物、睁眼闭眼、人物位置、灯神是否仍为烟雾形态、是否已经变为凡人，不得在相邻镜头丢失。
6. 线索视频是单条短视频，不拆成多集。分镜必须覆盖完整脚本，但不能机械按换行切分。
7. 镜头按“可被 H3 连续完成的表演段落”拆，不按换行或每句台词机械拆分。连续发生在同一场景、同一组角色、同一情绪推进里的说话、反应、小动作、轻微推拉摇移，可以合并到一个镜头中；只有大场景切换、角色视觉形态变化、关键反转、强视觉钩子、产品转折、行动引导或对话演绎超过 10 秒的段落才拆镜头。每个镜头 4-10 秒，低于 4 秒的半句、停顿、表情反应不能独立成镜，必须并入前后镜头；避免把一条 60-90 秒线索视频拆成 40 多个碎镜头。
8. 开头 3 秒必须有明确视觉钩子。产品植入前先完成冲突和情绪推进，行动引导单独收束。
9. 每个镜头必须生成导演分镜字段：shot_function、story_turn、shot_size、camera_angle、performance_action、sound_design、generation_risk。
10. shot_function 说明镜头在营销叙事中的功能，例如“开场钩子”“反转笑点”“产品植入”“信任证明”“行动引导”。
11. story_turn 写清楚本镜头从什么状态变成什么状态；如果只是信息承接，也要写“从 A 信息推进到 B 信息”。
12. shot_size 写景别，例如远景、中景、中近景、近景、特写；camera_angle 写机位，例如平视、低机位、高机位、侧拍、主观视角。
13. performance_action 必须把情绪翻译成可拍动作，不要只写“震惊/开心”，要写“手停住、眼睛睁大、身体后仰”等。
14. sound_design 规划台词、旁白、环境声、音效、停顿或 BGM 节奏；generation_risk 标注生成风险，例如“低”“中：多角色同框”“高：口型+变身”。
15. shot_type 只能是 dialogue、narration、performance、transition。只有画面内角色真实开口说话才使用 dialogue，并将 lip_sync_required 设为 true；必须优先填写 dialogue_lines 数组，每条包含 speaker、emotion、text、voice_text，按镜头内对白顺序排列，最多 3 条，因为 H3 全能参考最多支持 3 段音频。speaker/voice_text 保留为兼容字段，可汇总第一说话角色或全部台词。旁白和音效写入 sound_design，不进入 04 配音音频生成列表。
16. camera_movement 必须给出明确且克制的摄影运动，例如缓慢推进、轻微拉远、横向跟随、低角度上摇、环绕小半圈或固定镜头。根据情绪和叙事作用选择，不要所有镜头都固定。
17. transition_design 说明与下一镜如何衔接，例如动作匹配、视线匹配、同方向切换、遮挡转场、音频先行或直接硬切。避免花哨模板特效。
18. 所有文字使用中文。frame_prompt 和 video_prompt 必须能直接用于生成，并且只写本镜头相关资产。
19. 对白镜头的 video_prompt 要按 H3 全能参考成片来写：明确使用本镜头角色四视图、画面参考图/视频和该镜头音频，要求人物按音频自然开口、口型贴合音频、表情随情绪变化；不得再写“无声表演底片”。
20. 多角色配音按角色规划音色，但镜头内对白必须按 dialogue_lines 分条保存，不允许后一句覆盖前一句。例如同一镜头里旅人说“来杯....”随后灯神说“Sure.”，必须返回两条 dialogue_lines；如果本镜头会超过三轮对话，必须拆镜头。emotion 使用可审阅的中文，如“错愕转为恼火”“自信、带一点调侃”；voice_text 只保留该条 speaker 真正说出的台词，不包含角色名、旁白或舞台说明。

返回结构：
{
  "condensed_script":"结构精简稿",
  "assets":{
    "characters":[{"name":"","description":"","visual":"","style_anchor":"","aliases":[""]}],
    "scenes":[{"name":"","description":"","visual":"","aliases":[]}],
    "props":[{"name":"","description":"","visual":"","aliases":[]}],
    "costumes":[{"name":"","description":"","visual":"","aliases":[]}]
  },
  "shots":[{
    "index":1,
    "title":"",
    "script_excerpt":"",
    "summary":"",
    "duration":4,
    "shot_function":"开场钩子",
    "story_turn":"从平静状态转为冲突出现",
    "shot_size":"中近景",
    "camera_angle":"平视",
    "shot_type":"dialogue",
    "speaker":"",
    "emotion":"",
    "voice_text":"",
    "dialogue_lines":[{"speaker":"","emotion":"","text":"","voice_text":""}],
    "lip_sync_required":true,
    "action_beats":"",
    "performance_action":"",
    "camera_movement":"",
    "transition_design":"",
    "sound_design":"",
    "generation_risk":"低",
    "dialogue":"",
    "linked_characters":[],
    "linked_scenes":[],
    "linked_props":[],
    "linked_costumes":[],
    "frame_prompt":"",
    "video_prompt":""
  }]
}
PROMPT;
    }

    private function normalize(array $result, ?int $shotBudget = null): array
    {
        $assets = [];
        foreach (['characters', 'scenes', 'props', 'costumes'] as $kind) {
            $assets[$kind] = collect($result['assets'][$kind] ?? [])
                ->filter(fn ($item) => is_array($item) && trim((string) ($item['name'] ?? '')) !== '')
                ->map(fn ($item) => [
                    'name' => trim((string) $item['name']),
                    'description' => trim((string) ($item['description'] ?? '')),
                    'visual' => trim((string) ($item['visual'] ?? '')),
                    'style_anchor' => trim((string) ($item['style_anchor'] ?? '')),
                    'aliases' => array_values(array_filter(array_map('trim', (array) ($item['aliases'] ?? [])))),
                ])
                ->unique('name')
                ->values()
                ->all();
        }

        $validNames = [
            'linked_characters' => array_column($assets['characters'], 'name'),
            'linked_scenes' => array_column($assets['scenes'], 'name'),
            'linked_props' => array_column($assets['props'], 'name'),
            'linked_costumes' => array_column($assets['costumes'], 'name'),
        ];

        $shots = collect($result['shots'])
            ->filter(fn ($shot) => is_array($shot) && trim((string) ($shot['script_excerpt'] ?? '')) !== '')
            ->values()
            ->map(fn ($shot, $index) => [
                'index' => $index + 1,
                'title' => trim((string) ($shot['title'] ?? ('镜头 '.($index + 1)))),
                'script_excerpt' => trim((string) $shot['script_excerpt']),
                'summary' => trim((string) ($shot['summary'] ?? $shot['script_excerpt'])),
                'duration' => $this->normalizeShotDuration($shot),
                'shot_function' => trim((string) ($shot['shot_function'] ?? '剧情推进')),
                'story_turn' => trim((string) ($shot['story_turn'] ?? '承接上一镜并推进当前信息')),
                'shot_size' => trim((string) ($shot['shot_size'] ?? '中近景')),
                'camera_angle' => trim((string) ($shot['camera_angle'] ?? '平视')),
                'action_beats' => trim((string) ($shot['action_beats'] ?? '')),
                'performance_action' => trim((string) ($shot['performance_action'] ?? $shot['action_beats'] ?? '')),
                'dialogue' => trim((string) ($shot['dialogue'] ?? '')),
                'shot_type' => in_array(($shot['shot_type'] ?? ''), ['dialogue', 'narration', 'performance', 'transition'], true)
                    ? $shot['shot_type']
                    : (trim((string) ($shot['dialogue'] ?? '')) !== '' || $this->normalizeDialogueLines($shot) !== [] ? 'dialogue' : 'performance'),
                'speaker' => trim((string) ($shot['speaker'] ?? '')),
                'emotion' => trim((string) ($shot['emotion'] ?? '自然')),
                'voice_text' => trim((string) ($shot['voice_text'] ?? $shot['dialogue'] ?? '')),
                'dialogue_lines' => $this->normalizeDialogueLines($shot),
                'lip_sync_required' => (bool) ($shot['lip_sync_required'] ?? (trim((string) ($shot['dialogue'] ?? '')) !== '' || $this->normalizeDialogueLines($shot) !== [])),
                'camera_movement' => trim((string) ($shot['camera_movement'] ?? '稳定中近景，按主体动作轻微跟随')),
                'transition_design' => trim((string) ($shot['transition_design'] ?? '动作匹配或视线匹配，保持空间方向连续')),
                'sound_design' => trim((string) ($shot['sound_design'] ?? '保留台词或旁白，环境声克制，关键停顿清楚')),
                'generation_risk' => trim((string) ($shot['generation_risk'] ?? '低')),
                'linked_characters' => array_values(array_intersect((array) ($shot['linked_characters'] ?? []), $validNames['linked_characters'])),
                'linked_scenes' => array_values(array_intersect((array) ($shot['linked_scenes'] ?? []), $validNames['linked_scenes'])),
                'linked_props' => array_values(array_intersect((array) ($shot['linked_props'] ?? []), $validNames['linked_props'])),
                'linked_costumes' => array_values(array_intersect((array) ($shot['linked_costumes'] ?? []), $validNames['linked_costumes'])),
                'frame_prompt' => trim((string) ($shot['frame_prompt'] ?? '')),
                'video_prompt' => trim((string) ($shot['video_prompt'] ?? '')),
            ])
            ->all();
        $shots = $this->coalesceOverFragmentedShots($shots, $shotBudget);

        return [
            'condensed_script' => trim((string) ($result['condensed_script'] ?? '')),
            'assets' => $assets,
            'shots' => $shots,
        ];
    }

    private function normalizeShotDuration(array $shot): float
    {
        $provided = is_numeric($shot['duration'] ?? null) ? (float) $shot['duration'] : 0;
        $text = trim((string) ($shot['voice_text'] ?? $shot['dialogue'] ?? $shot['script_excerpt'] ?? ''));
        $estimated = $text === '' ? 4.0 : 2.5 + (mb_strlen($text) / 6.5);
        $duration = $provided > 0 ? max($provided, $estimated) : $estimated;

        return round(min(10, max(4, $duration)), 1);
    }

    /**
     * @return array<int, array{speaker: string, emotion: string, text: string, voice_text: string}>
     */
    private function normalizeDialogueLines(array $shot): array
    {
        $lines = [];
        foreach ((array) ($shot['dialogue_lines'] ?? []) as $line) {
            if (! is_array($line)) {
                continue;
            }
            $text = trim((string) ($line['text'] ?? $line['dialogue'] ?? $line['original_text'] ?? ''));
            $voiceText = trim((string) ($line['voice_text'] ?? $line['voiceText'] ?? $text));
            if ($text === '' && $voiceText === '') {
                continue;
            }
            $lines[] = [
                'speaker' => trim((string) ($line['speaker'] ?? $shot['speaker'] ?? '')),
                'emotion' => trim((string) ($line['emotion'] ?? $shot['emotion'] ?? '自然')),
                'text' => $text !== '' ? $text : $voiceText,
                'voice_text' => $voiceText !== '' ? $voiceText : $text,
            ];
        }

        if ($lines === []) {
            $dialogue = trim((string) ($shot['dialogue'] ?? ''));
            $voiceText = trim((string) ($shot['voice_text'] ?? $dialogue));
            if ($dialogue !== '' || $voiceText !== '') {
                $lines = $this->splitInlineSpeakerDialogue($dialogue !== '' ? $dialogue : $voiceText, $shot);
                if ($lines === []) {
                    $lines[] = [
                        'speaker' => trim((string) ($shot['speaker'] ?? '')),
                        'emotion' => trim((string) ($shot['emotion'] ?? '自然')),
                        'text' => $dialogue !== '' ? $dialogue : $voiceText,
                        'voice_text' => $voiceText !== '' ? $voiceText : $dialogue,
                    ];
                }
            }
        }

        return array_slice($lines, 0, 3);
    }

    /**
     * @return array<int, array{speaker: string, emotion: string, text: string, voice_text: string}>
     */
    private function splitInlineSpeakerDialogue(string $dialogue, array $shot): array
    {
        $dialogue = trim($dialogue);
        if ($dialogue === '') {
            return [];
        }

        preg_match_all('/([\p{Han}A-Za-z0-9_（）()·]{1,24})[：:]/u', $dialogue, $matches, PREG_OFFSET_CAPTURE);
        if (count($matches[0] ?? []) < 2) {
            return [];
        }

        $segments = [];
        $count = count($matches[0]);
        for ($i = 0; $i < $count && count($segments) < 3; $i++) {
            $speaker = $this->resolveDialogueSpeaker((string) $matches[1][$i][0], $shot);
            if ($speaker === '') {
                continue;
            }

            $start = (int) $matches[0][$i][1] + strlen((string) $matches[0][$i][0]);
            $end = $i + 1 < $count ? (int) $matches[0][$i + 1][1] : strlen($dialogue);
            $text = trim(substr($dialogue, $start, max(0, $end - $start)));
            if ($text === '') {
                continue;
            }

            $segments[] = [
                'speaker' => $speaker,
                'emotion' => trim((string) ($shot['emotion'] ?? '自然')),
                'text' => $text,
                'voice_text' => $text,
            ];
        }

        return count($segments) >= 2 ? $segments : [];
    }

    private function resolveDialogueSpeaker(string $speaker, array $shot): string
    {
        $speaker = trim(preg_replace('/^[“”"\'\s，,。.!！?？、；;）)】\]]+|[“”"\'\s，,。.!！?？、；;（(【\[]+$/u', '', $speaker) ?? '');
        if ($speaker === '') {
            return '';
        }

        $candidates = array_filter(array_map(
            static fn ($item) => trim((string) $item),
            array_merge((array) ($shot['linked_characters'] ?? []), (array) ($shot['linkedCharacters'] ?? []), [(string) ($shot['speaker'] ?? '')])
        ));

        foreach ($candidates as $candidate) {
            if ($candidate === $speaker || str_starts_with($candidate, $speaker.'（') || str_contains($candidate, $speaker)) {
                return $candidate;
            }
        }

        return $speaker;
    }

    /**
     * Model outputs can still over-split into half-sentence reaction shots. Merge
     * nearby fragments into production shots while preserving all source facts.
     *
     * @param  array<int, array<string, mixed>>  $shots
     * @return array<int, array<string, mixed>>
     */
    private function coalesceOverFragmentedShots(array $shots, ?int $shotBudget): array
    {
        $target = $shotBudget !== null ? min(14, max(6, $shotBudget)) : 14;
        if (count($shots) <= $target + 2) {
            return $this->reindexShots($shots);
        }

        $groups = [];
        $current = [];
        $currentDuration = 0.0;
        foreach ($shots as $shot) {
            $duration = (float) ($shot['duration'] ?? 4);
            $isHardBreak = $this->isHardShotBreak($shot);
            $wouldOverflow = $current !== [] && $currentDuration >= 4 && ($currentDuration + $duration) > 10;
            if ($current !== [] && ($isHardBreak || $wouldOverflow)) {
                $groups[] = $current;
                $current = [];
                $currentDuration = 0.0;
            }
            $current[] = $shot;
            $currentDuration += $duration;
        }
        if ($current !== []) {
            $groups[] = $current;
        }

        while (count($groups) > $target) {
            $mergeIndex = $this->smallestMergeableGroupIndex($groups);
            if ($mergeIndex === null) {
                break;
            }
            $groups[$mergeIndex] = array_merge($groups[$mergeIndex], $groups[$mergeIndex + 1]);
            array_splice($groups, $mergeIndex + 1, 1);
        }

        return $this->reindexShots(array_map(fn ($group) => $this->mergeShotGroup($group), $groups));
    }

    private function isHardShotBreak(array $shot): bool
    {
        $text = implode(' ', [
            (string) ($shot['shot_function'] ?? ''),
            (string) ($shot['story_turn'] ?? ''),
            (string) ($shot['summary'] ?? ''),
            (string) ($shot['script_excerpt'] ?? ''),
        ]);

        return (bool) preg_match('/大场景切换|视觉形态变化|变身|变成凡人|产品植入|信任证明|行动引导|结尾|收束/u', $text);
    }

    /**
     * @param  array<int, array<int, array<string, mixed>>>  $groups
     */
    private function smallestMergeableGroupIndex(array $groups): ?int
    {
        $bestIndex = null;
        $bestDuration = PHP_FLOAT_MAX;
        for ($i = 0; $i < count($groups) - 1; $i++) {
            $duration = $this->groupDuration($groups[$i]) + $this->groupDuration($groups[$i + 1]);
            if ($duration < $bestDuration) {
                $bestDuration = $duration;
                $bestIndex = $i;
            }
        }

        return $bestIndex;
    }

    /**
     * @param  array<int, array<string, mixed>>  $group
     */
    private function groupDuration(array $group): float
    {
        return array_sum(array_map(fn ($shot) => (float) ($shot['duration'] ?? 4), $group));
    }

    /**
     * @param  array<int, array<string, mixed>>  $group
     * @return array<string, mixed>
     */
    private function mergeShotGroup(array $group): array
    {
        if (count($group) === 1) {
            $shot = $group[0];
            $shot['duration'] = min(10, max(4, (float) ($shot['duration'] ?? 4)));

            return $shot;
        }

        $first = $group[0];
        $last = $group[count($group) - 1];
        $dialogueParts = array_values(array_filter(array_map(fn ($shot) => trim((string) ($shot['dialogue'] ?? '')), $group)));
        $voiceParts = array_values(array_filter(array_map(fn ($shot) => trim((string) ($shot['voice_text'] ?? '')), $group)));
        $dialogueLines = array_slice(array_values(array_merge(...array_map(fn ($shot) => (array) ($shot['dialogue_lines'] ?? []), $group))), 0, 3);
        $speakers = array_values(array_unique(array_filter(array_map(fn ($shot) => trim((string) ($shot['speaker'] ?? '')), $group))));
        $hasDialogue = count($dialogueLines) > 0 || count($dialogueParts) > 0 || count($voiceParts) > 0;
        $merged = $first;
        $merged['title'] = trim((string) ($first['title'] ?? '')) === trim((string) ($last['title'] ?? ''))
            ? trim((string) ($first['title'] ?? ''))
            : trim((string) ($first['title'] ?? '')).' / '.trim((string) ($last['title'] ?? ''));
        $merged['script_excerpt'] = $this->joinUnique($group, 'script_excerpt', "\n");
        $merged['summary'] = $this->joinUnique($group, 'summary', '；');
        $merged['duration'] = min(10, max(4, $this->groupDuration($group)));
        $merged['shot_type'] = $hasDialogue ? 'dialogue' : (string) ($first['shot_type'] ?? 'performance');
        $merged['speaker'] = count($speakers) === 1 ? $speakers[0] : implode('、', $speakers);
        $merged['emotion'] = $this->joinUnique($group, 'emotion', '；');
        $merged['dialogue'] = implode("\n", $dialogueParts);
        $merged['voice_text'] = implode("\n", $voiceParts);
        $merged['dialogue_lines'] = $dialogueLines;
        $merged['lip_sync_required'] = $hasDialogue;
        $merged['action_beats'] = $this->joinUnique($group, 'action_beats', '；');
        $merged['performance_action'] = $this->joinUnique($group, 'performance_action', '；');
        $merged['camera_movement'] = $this->joinUnique($group, 'camera_movement', '；');
        $merged['transition_design'] = trim((string) ($last['transition_design'] ?? $first['transition_design'] ?? ''));
        $merged['sound_design'] = $this->joinUnique($group, 'sound_design', '；');
        $merged['generation_risk'] = str_contains($this->joinUnique($group, 'generation_risk', '；'), '高') ? '高：合并镜头需检查口型和动作连续' : '中：合并镜头需检查节奏';
        foreach (['linked_characters', 'linked_scenes', 'linked_props', 'linked_costumes'] as $key) {
            $merged[$key] = array_values(array_unique(array_merge(...array_map(fn ($shot) => (array) ($shot[$key] ?? []), $group))));
        }
        $merged['frame_prompt'] = trim((string) ($first['frame_prompt'] ?? ''));
        $merged['video_prompt'] = $this->joinUnique($group, 'video_prompt', "\n");

        return $merged;
    }

    /**
     * @param  array<int, array<string, mixed>>  $shots
     */
    private function joinUnique(array $shots, string $key, string $glue): string
    {
        return implode($glue, array_values(array_unique(array_filter(array_map(fn ($shot) => trim((string) ($shot[$key] ?? '')), $shots)))));
    }

    /**
     * @param  array<int, array<string, mixed>>  $shots
     * @return array<int, array<string, mixed>>
     */
    private function reindexShots(array $shots): array
    {
        return array_values(array_map(function (array $shot, int $index) {
            $shot['index'] = $index + 1;
            return $shot;
        }, $shots, array_keys($shots)));
    }

    private function http(string $apiKey): PendingRequest
    {
        $request = Http::connectTimeout(20)->timeout(240)->withToken($apiKey);
        $proxy = trim((string) config('ai_gateway.proxy', ''));

        return $proxy === ''
            ? $request
            : $request->withOptions(['proxy' => $proxy, 'curl' => [CURLOPT_NOPROXY => '']]);
    }
}
