<?php

namespace App\Services\Copywriting;

use App\Exceptions\RunException;
use App\Models\AiApiIntegration;
use App\Models\ContentMaterial;
use App\Models\Product;
use App\Models\User;
use App\Models\UserPersonalInfo;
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

class CopywritingGenerationService
{
    public function generate(User $user, array $materials, array $context, string $model, array $settings): array
    {
        $integration = AiApiIntegration::requireDefault(AiApiIntegration::CATEGORY_CHAT);
        $model = $integration->model;
        $apiKey = trim((string) ($integration?->api_key ?: config('ai_gateway.yunwu_api_key')));
        if ($apiKey === '') {
            throw new RuntimeException('AI 文案服务暂时不可用，请联系管理员。');
        }

        $minimum = app(YunwuBilling::class)->minimumCharge('chat', $model);
        $balance = (float) (UserWallet::query()->whereKey($user->id)->value('balance') ?? 0);
        if ($balance < $minimum) {
            throw new RuntimeException('账户余额不足，请先充值。');
        }

        $payload = [
            'materials' => collect($materials)->map(fn (ContentMaterial $item) => [
                'title' => $item->title,
                'content' => $item->cleaned_text ?: ($item->transcript ?: $item->original_text),
            ])->values()->all(),
            'knowledge_assets' => collect($context['knowledge_assets'] ?? [])->map(fn (UserPersonalInfo $item) => [
                'title' => $item->title, 'type' => $item->type, 'content' => $item->content,
            ])->values()->all(),
            'product' => ($context['product'] ?? null) instanceof Product ? [
                'name' => $context['product']->name,
                'description' => $context['product']->description,
                'selling_points' => $context['product']->selling_points,
                'price' => $context['product']->price_text,
                'conversion_action' => $context['product']->conversion_action,
            ] : null,
            'settings' => $settings,
        ];

        $url = rtrim((string) ($integration?->base_url ?: config('ai_gateway.yunwu_base_url')), '/')
            .'/'.ltrim((string) ($integration?->endpoint_path ?: '/chat/completions'), '/');
        try {
            $response = $this->http($apiKey)->post($url, [
                'model' => $model,
                'messages' => [
                    ['role' => 'system', 'content' => '你是资深中文新媒体文案编辑。学习素材的选题、结构和情绪机制，但不得照搬原文。结合可选知识资产和商品事实，按目标平台、分类、字数及用户要求生成原创文案。只返回 JSON：{"title":"标题","content":"正文"}。不得编造产品事实。'],
                    ['role' => 'user', 'content' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
                ],
                'temperature' => 0.55,
                'response_format' => ['type' => 'json_object'],
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('AI 文案服务连接超时，请稍后重试；本次不会扣费。');
        }

        if (!$response->successful()) {
            throw new RuntimeException('AI 文案生成暂时失败，请稍后重试。');
        }

        $body = $response->json() ?: [];
        $raw = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim((string) data_get($body, 'choices.0.message.content', '')));
        $result = json_decode((string) $raw, true);
        $title = trim((string) ($result['title'] ?? ''));
        $content = trim((string) ($result['content'] ?? ''));
        if ($title === '' || $content === '') {
            throw new RuntimeException('AI 返回的文案不完整，请重新生成。');
        }

        $billing = app(YunwuBilling::class)->chat($model, (array) ($body['usage'] ?? []), $body);
        $amount = max(0.01, round((float) ($billing['billable_cost'] ?? 0), 4));
        try {
            DB::transaction(function () use ($user, $amount, $model, $billing) {
                app(UserActions::class)->walletChange(
                    'balance', (int) $user->id, false, $amount, 'AI 文案生成', null,
                    UserTransaction::TransactionType_AiGateway,
                    ['source' => 'copywriting_center', 'model' => $model, 'billing' => $billing],
                    Carbon::now()
                );
            });
        } catch (RunException $exception) {
            throw new RuntimeException($exception->getMessage());
        }

        return ['title' => $title, 'content' => $content, 'model' => $model, 'billing' => $billing + ['charged' => $amount]];
    }

    private function http(string $apiKey): PendingRequest
    {
        $request = Http::connectTimeout(20)->timeout(240)->withToken($apiKey);
        $proxy = trim((string) config('ai_gateway.proxy', ''));

        if ($proxy !== '') {
            $request = $request->withOptions([
                'proxy' => $proxy,
                'curl' => [CURLOPT_NOPROXY => ''],
            ]);
        }

        return $request;
    }
}
