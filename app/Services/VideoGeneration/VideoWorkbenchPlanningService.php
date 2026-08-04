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
use RuntimeException;

class VideoWorkbenchPlanningService
{
    public function plan(User $user, array $input): array
    {
        $integration = AiApiIntegration::defaultFor(AiApiIntegration::CATEGORY_CHAT);
        $apiKey = trim((string) ($integration?->api_key ?: config('ai_gateway.yunwu_api_key')));
        if ($apiKey === '') {
            throw new RuntimeException('AI 脚本拆解服务暂时不可用，请联系管理员。');
        }

        $model = trim((string) ($input['model'] ?? $integration?->model ?: config('ai_gateway.default_chat_model', 'gpt-5.5')));
        $minimum = app(YunwuBilling::class)->minimumCharge('chat', $model);
        $balance = (float) (UserWallet::query()->whereKey($user->id)->value('balance') ?? 0);
        if ($balance < $minimum) {
            throw new RuntimeException('账户余额不足，请先充值。');
        }

        $url = rtrim((string) ($integration?->base_url ?: config('ai_gateway.yunwu_base_url')), '/')
            .'/'.ltrim((string) ($integration?->endpoint_path ?: '/chat/completions'), '/');
        try {
            $response = $this->http($apiKey)->post($url, [
                'model' => $model,
                'messages' => [
                    ['role' => 'system', 'content' => $this->systemPrompt()],
                    ['role' => 'user', 'content' => json_encode([
                        'mode' => $input['mode'],
                        'title' => $input['title'] ?? '',
                        'script' => $input['script'],
                        'visual_style' => $input['visual_style'] ?? '',
                        'content_style' => $input['content_style'] ?? '',
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
                ],
                'temperature' => 0.25,
                'response_format' => ['type' => 'json_object'],
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('AI 脚本拆解连接超时，请稍后重试；本次不会扣费。');
        }

        if (! $response->successful()) {
            throw new RuntimeException('AI 脚本拆解失败，请稍后重试；本次不会扣费。');
        }

        $body = $response->json() ?: [];
        $raw = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim((string) data_get($body, 'choices.0.message.content', '')));
        $result = json_decode((string) $raw, true);
        if (! is_array($result) || ! is_array($result['assets'] ?? null) || empty($result['shots']) || ! is_array($result['shots'])) {
            throw new RuntimeException('AI 返回的脚本规划不完整，请重新拆解；本次不会扣费。');
        }

        $result = $this->normalize($result);
        if ($result['shots'] === []) {
            throw new RuntimeException('AI 未能生成有效分镜，请重新拆解；本次不会扣费。');
        }

        $billing = app(YunwuBilling::class)->chat($model, (array) ($body['usage'] ?? []), $body);
        $amount = max(0.01, round((float) ($billing['billable_cost'] ?? 0), 4));
        try {
            DB::transaction(function () use ($user, $amount, $model, $billing) {
                app(UserActions::class)->walletChange(
                    'balance', (int) $user->id, false, $amount, 'AI 视频脚本拆解', null,
                    UserTransaction::TransactionType_AiGateway,
                    ['source' => 'video_workbench_plan', 'model' => $model, 'billing' => $billing],
                    Carbon::now()
                );
            });
        } catch (RunException $exception) {
            throw new RuntimeException($exception->getMessage());
        }

        return $result + ['model' => $model, 'billing' => $billing + ['charged' => $amount]];
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
你是短视频导演和资产连续性规划师。请只根据当前输入脚本的事实，一次性完成分镜和资产规划，并只返回 JSON。

重要规则：
1. 绝不沿用示例角色或默认资产，不得凭空加入妈妈、孩子、小狐狸等脚本未出现的对象。
2. 先完整识别角色、重复场景、关键道具和明确服装。相同对象只建立一份共享资产；脚本没有明确服装时，服装数组可以为空。
3. 每个镜头只关联本镜实际出现或明确使用的资产，关联名称必须与资产列表中的 name 完全一致。
4. 保留关键事实和连续状态，例如闭眼、受伤、物品持有者、门窗开关、人物所在位置，不得在相邻镜头丢失。
5. 分镜覆盖完整脚本，script_excerpt 尽量保留原句。线索视频是单条短视频，不拆成多集。
6. 所有文字使用中文。frame_prompt 和 video_prompt 要能直接用于生成，并且只写本镜相关资产。

返回结构：
{
  "condensed_script":"结构精简稿",
  "assets":{
    "characters":[{"name":"","description":"","visual":"","aliases":[""]}],
    "scenes":[{"name":"","description":"","visual":"","aliases":[]}],
    "props":[{"name":"","description":"","visual":"","aliases":[]}],
    "costumes":[{"name":"","description":"","visual":"","aliases":[]}]
  },
  "shots":[{
    "index":1,"title":"","script_excerpt":"","summary":"","duration":4,
    "action_beats":"","dialogue":"","linked_characters":[],"linked_scenes":[],
    "linked_props":[],"linked_costumes":[],"frame_prompt":"","video_prompt":""
  }]
}
PROMPT;
    }

    private function normalize(array $result): array
    {
        $assets = [];
        foreach (['characters', 'scenes', 'props', 'costumes'] as $kind) {
            $assets[$kind] = collect($result['assets'][$kind] ?? [])->filter(fn ($item) => is_array($item) && trim((string) ($item['name'] ?? '')) !== '')
                ->map(fn ($item) => [
                    'name' => trim((string) $item['name']),
                    'description' => trim((string) ($item['description'] ?? '')),
                    'visual' => trim((string) ($item['visual'] ?? '')),
                    'aliases' => array_values(array_filter(array_map('trim', (array) ($item['aliases'] ?? [])))),
                ])->unique('name')->values()->all();
        }

        $validNames = [
            'linked_characters' => array_column($assets['characters'], 'name'),
            'linked_scenes' => array_column($assets['scenes'], 'name'),
            'linked_props' => array_column($assets['props'], 'name'),
            'linked_costumes' => array_column($assets['costumes'], 'name'),
        ];

        $shots = collect($result['shots'])->filter(fn ($shot) => is_array($shot) && trim((string) ($shot['script_excerpt'] ?? '')) !== '')
            ->values()->map(fn ($shot, $index) => [
                'index' => $index + 1,
                'title' => trim((string) ($shot['title'] ?? ('镜头 '.($index + 1)))),
                'script_excerpt' => trim((string) $shot['script_excerpt']),
                'summary' => trim((string) ($shot['summary'] ?? $shot['script_excerpt'])),
                'duration' => min(8, max(2, (float) ($shot['duration'] ?? 4))),
                'action_beats' => trim((string) ($shot['action_beats'] ?? '')),
                'dialogue' => trim((string) ($shot['dialogue'] ?? '')),
                'linked_characters' => array_values(array_intersect((array) ($shot['linked_characters'] ?? []), $validNames['linked_characters'])),
                'linked_scenes' => array_values(array_intersect((array) ($shot['linked_scenes'] ?? []), $validNames['linked_scenes'])),
                'linked_props' => array_values(array_intersect((array) ($shot['linked_props'] ?? []), $validNames['linked_props'])),
                'linked_costumes' => array_values(array_intersect((array) ($shot['linked_costumes'] ?? []), $validNames['linked_costumes'])),
                'frame_prompt' => trim((string) ($shot['frame_prompt'] ?? '')),
                'video_prompt' => trim((string) ($shot['video_prompt'] ?? '')),
            ])->all();

        return [
            'condensed_script' => trim((string) ($result['condensed_script'] ?? '')),
            'assets' => $assets,
            'shots' => $shots,
        ];
    }

    private function http(string $apiKey): PendingRequest
    {
        $request = Http::connectTimeout(20)->timeout(240)->withToken($apiKey);
        $proxy = trim((string) config('ai_gateway.proxy', ''));
        return $proxy === '' ? $request : $request->withOptions(['proxy' => $proxy, 'curl' => [CURLOPT_NOPROXY => '']]);
    }
}
