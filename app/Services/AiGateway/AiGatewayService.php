<?php

namespace App\Services\AiGateway;

use App\Models\AiGatewayDailyCounter;
use App\Models\AiGatewayModelPolicy;
use App\Models\AiGatewayMonthlyCounter;
use App\Models\AiGatewayRequestLog;
use App\Models\AiGatewayUserLimit;
use App\Models\AiApiIntegration;
use App\Models\PlatformApiKey;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use GuzzleHttp\Psr7\Response as PsrResponse;
use RuntimeException;

class AiGatewayService
{
    public function authenticate(Request $request): PlatformApiKey
    {
        $authorization = (string) $request->header('Authorization', '');
        if (!preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
            throw new RuntimeException('Missing bearer token.');
        }

        $plainKey = trim($matches[1]);
        $apiKey = PlatformApiKey::where('key_hash', PlatformApiKey::hashPlainKey($plainKey))->first();
        if (!$apiKey || !$apiKey->isActive()) {
            throw new RuntimeException('Invalid or disabled API key.');
        }

        return $apiKey;
    }

    public function prepareAccess(PlatformApiKey $apiKey, string $requestType, ?string $model, Request $request): array
    {
        $limit = AiGatewayUserLimit::ensureForUser((int) $apiKey->user_id);
        if ($limit->status !== 'active') {
            throw new RuntimeException('User API gateway access is disabled.');
        }

        $policy = $this->resolveModelPolicy($requestType, $model);
        $this->assertModelAllowed($apiKey, $limit, $policy->model);
        $this->assertRateLimit($apiKey, $request);
        $this->assertQuota($apiKey, $limit, $requestType);

        $reserveCost = $this->reserveCost($policy);
        $wallet = UserWallet::firstOrCreate(['id' => (int) $apiKey->user_id]);
        if ((float) $wallet->balance <= 0 || ((float) $wallet->balance < $reserveCost)) {
            throw new RuntimeException('Insufficient account balance.');
        }

        return [$limit, $policy, $reserveCost];
    }

    public function forwardChat(Request $request, AiGatewayModelPolicy $policy): Response
    {
        $payload = $request->all();
        $payload['model'] = $policy->upstream_model;
        $integration = $this->defaultIntegration(AiApiIntegration::CATEGORY_CHAT, $policy->upstream_model);

        return Http::timeout(180)
            ->withToken($this->integrationApiKey($integration, (string) config('ai_gateway.yunwu_api_key')))
            ->withHeaders(['Content-Type' => 'application/json'])
            ->post($this->integrationUrl($integration, '/chat/completions'), $payload);
    }

    public function forwardImageEdit(Request $request, AiGatewayModelPolicy $policy): Response
    {
        $integration = $this->imageIntegrationForModel($policy->upstream_model, $policy);
        $url = $this->integrationUrl($integration, '/images/edits', false);
        if (strtolower(trim((string) ($integration?->provider ?? ''))) === 'youkou') {
            return $this->forwardYoukouImageEdit($request, $policy, $integration, $url);
        }
        $client = Http::timeout(240)
            ->connectTimeout(15)
            ->withOptions($this->imageRequestOptions($url, $integration, 240))
            ->withToken($this->integrationApiKey($integration, $this->imageProviderFallbackKey($integration)))
            ->withHeaders(['Expect' => '']);

        $multipart = [];
        foreach (['image', 'mask'] as $field) {
            // The controller creates reference files after validation has cached
            // Request::allFiles(), so read the live Symfony FileBag directly.
            $file = $request->files->get($field);
            if (! $file) continue;
            foreach (is_array($file) ? $file : [$file] as $item) {
                $multipart[] = [
                    'name' => is_array($file) ? $field.'[]' : $field,
                    'contents' => file_get_contents($item->getRealPath()),
                    'filename' => $item->getClientOriginalName(),
                ];
            }
        }

        $payload = $request->except(['image', 'mask', 'model']);
        // The workbench alias is already normalized for generations; edits must
        // send the same upstream model name, while retaining pixel dimensions.
        $payload['model'] = $policy->upstream_model === 'gpt-image-2-official'
            ? 'gpt-image-2'
            : $policy->upstream_model;
        foreach ($payload as $name => $value) {
            if ($value === null) continue;
            $multipart[] = [
                'name' => $name,
                'contents' => is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE),
            ];
        }

        return $client->asMultipart()->send('POST', $url, ['multipart' => $multipart]);
    }

    private function forwardYoukouImageEdit(
        Request $request,
        AiGatewayModelPolicy $policy,
        AiApiIntegration $integration,
        string $url
    ): Response {
        $token = $this->integrationApiKey($integration, $this->imageProviderFallbackKey($integration));
        $files = $request->files->get('image');
        $images = [];

        foreach (is_array($files) ? $files : array_filter([$files]) as $file) {
            $uploadUrl = $this->integrationUrl($integration, '/media/uploads', false);
            $upload = Http::timeout(120)
                ->connectTimeout(15)
                ->withOptions($this->imageRequestOptions($uploadUrl, $integration, 120))
                ->withToken($token)
                ->attach('file', file_get_contents($file->getRealPath()), $file->getClientOriginalName())
                ->post($uploadUrl);

            if (! $upload->successful()) {
                return $upload;
            }

            $uploadedUrl = trim((string) ($upload->json('url') ?: $upload->json('data.url')));
            if ($uploadedUrl === '') {
                throw new RuntimeException('Youkou reference upload returned no URL.');
            }
            $images[] = $uploadedUrl;
        }

        if ($images === []) {
            throw new RuntimeException('Youkou image edit requires at least one reference image.');
        }

        $payload = $request->except(['image', 'mask', 'model']);
        $payload['model'] = $policy->upstream_model;
        $payload['images'] = $images;

        return Http::timeout(240)
            ->connectTimeout(15)
            ->withOptions($this->imageRequestOptions($url, $integration, 240))
            ->withToken($token)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->post($url, $payload);
    }

    public function forwardGoofishImageEdit(Request $request): Response
    {
        $policy = $this->resolveModelPolicy('image_edit', $request->input('model'));

        return $this->forwardImageEdit($request, $policy);
    }

    public function forwardImageGeneration(Request $request, AiGatewayModelPolicy $policy): Response
    {
        $payload = $request->only([
            'prompt',
            'size',
            'quality',
            'style',
            'background',
            'response_format',
        ]);
        $primaryModel = $policy->upstream_model;
        $payload['model'] = $primaryModel;
        $payload['n'] = 1;
        if ($primaryModel === 'gpt-image-2' && blank($payload['quality'] ?? null)) {
            $payload['quality'] = 'auto';
        }
        $models = [$primaryModel];
        if ($primaryModel === 'gpt-image-2' && $this->hasToapisImageFallback()) {
            $models[] = 'gpt-image-2-official';
        }
        $deadline = microtime(true) + 240;

        $response = null;
        $lastException = null;
        foreach ($models as $model) {
            $integration = $this->imageIntegrationForModel($model, $policy);
            $url = $this->integrationUrl($integration, '/images/generations');
            $token = $this->integrationApiKey($integration, $this->imageProviderFallbackKey($integration));
            $body = $this->imageGenerationBodyForModel($payload, $model, $integration);
            // Image requests are not guaranteed to be idempotent. A timeout or 5xx response can
            // still finish upstream, so retrying may create and charge for duplicate images.
            $maxAttempts = 1;
            for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
                $remainingSeconds = (int) floor($deadline - microtime(true));
                if ($remainingSeconds < 20) {
                    break 2;
                }

                $timeoutSeconds = min(210, $remainingSeconds);
                $client = Http::timeout(min(210, $remainingSeconds))
                    ->connectTimeout(15)
                    ->withOptions($this->imageRequestOptions($url, $integration, $timeoutSeconds))
                    ->withToken($token)
                    ->withHeaders(['Content-Type' => 'application/json']);

                try {
                    $response = $client->post($url, $body);
                } catch (\Throwable $exception) {
                    // A disconnected synchronous image request can still complete upstream.
                    // Never submit a fallback when the primary outcome is ambiguous.
                    throw $exception;
                }

                if ($model === $primaryModel && $this->isDefinitiveImageRejection($response)) {
                    continue;
                }

                return $this->completeAsyncImageGenerationIfNeeded($response, $integration, $token);
            }
        }

        if (!$response && $lastException) {
            throw $lastException;
        }

        return $response;
    }

    private function hasToapisImageFallback(): bool
    {
        try {
            return AiApiIntegration::query()
                ->where('category', AiApiIntegration::CATEGORY_IMAGE)
                ->where('enabled', true)
                ->where('provider', 'toapis')
                ->where('model', 'gpt-image-2-official')
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    private function isDefinitiveImageRejection(Response $response): bool
    {
        return in_array($response->status(), [400, 401, 402, 403, 404, 409, 422, 429], true);
    }

    public function recordResult(
        Request $request,
        PlatformApiKey $apiKey,
        AiGatewayUserLimit $limit,
        AiGatewayModelPolicy $policy,
        string $requestType,
        string $endpoint,
        float $startedAt,
        ?Response $upstream,
        ?string $errorMessage = null
    ): AiGatewayRequestLog {
        $body = $upstream?->body() ?? '';
        $data = $upstream?->json() ?? [];
        $usage = is_array($data) ? ($data['usage'] ?? []) : [];
        $success = $upstream && $upstream->successful();
        $billed = $success ? $this->estimateCost($policy, is_array($usage) ? $usage : null) : 0;
        $cachedTokens = $this->cachedTokens(is_array($usage) ? $usage : []);

        return DB::transaction(function () use ($request, $apiKey, $limit, $policy, $requestType, $endpoint, $startedAt, $upstream, $errorMessage, $body, $usage, $success, $billed, $cachedTokens) {
            if ($success && $billed > 0) {
                $this->debitUnifiedBalance((int) $apiKey->user_id, $billed, $policy, $requestType, $endpoint);
            }

            $this->incrementCounters((int) $apiKey->user_id, (int) $apiKey->id, $requestType, $billed);

            $apiKey->forceFill([
                'last_used_at' => now(),
                'last_used_ip' => $request->ip(),
            ])->save();

            return AiGatewayRequestLog::create([
                'request_id' => 'gw_'.Str::uuid()->toString(),
                'user_id' => $apiKey->user_id,
                'api_key_id' => $apiKey->id,
                'endpoint' => $endpoint,
                'method' => $request->method(),
                'request_type' => $requestType,
                'model' => $policy->model,
                'upstream_model' => $policy->upstream_model,
                'status' => $success ? 'success' : 'failed',
                'http_status' => $upstream?->status() ?? 500,
                'upstream_status' => $upstream?->status(),
                'prompt_tokens' => $usage['prompt_tokens'] ?? null,
                'completion_tokens' => $usage['completion_tokens'] ?? null,
                'cached_tokens' => $cachedTokens ?: null,
                'total_tokens' => $usage['total_tokens'] ?? null,
                'estimated_cost' => $this->estimateCost($policy, is_array($usage) ? $usage : null),
                'actual_cost' => null,
                'billed_amount' => $billed,
                'error_code' => $success ? null : (is_array($upstream?->json()) ? data_get($upstream->json(), 'error.code') : null),
                'error_message' => $success ? null : ($errorMessage ?: mb_substr($body, 0, 1000)),
                'latency_ms' => (int) ((microtime(true) - $startedAt) * 1000),
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'request_body_hash' => hash('sha256', json_encode($request->except(['image', 'mask']), JSON_UNESCAPED_UNICODE)),
                'response_body_hash' => $body !== '' ? hash('sha256', $body) : null,
            ]);
        });
    }

    public function openAiError(string $message, int $status = 401): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'error' => [
                'message' => $message,
                'type' => 'invalid_request_error',
                'code' => $status,
            ],
        ], $status);
    }

    private function debitUnifiedBalance(int $userId, float $amount, AiGatewayModelPolicy $policy, string $requestType, string $endpoint): void
    {
        $wallet = UserWallet::where('id', $userId)->lockForUpdate()->first();
        if (! $wallet) {
            $wallet = new UserWallet();
            $wallet->id = $userId;
        }

        $wallet->balance = max(0, round((float) $wallet->balance - $amount, 4));
        $wallet->total_consumption = round((float) $wallet->total_consumption + $amount, 4);
        $wallet->save();

        $transaction = new UserTransaction();
        $transaction->user_id = $userId;
        $transaction->point_type = 'balance';
        $transaction->type = false;
        $transaction->price = round($amount, 4);
        $transaction->order_id = null;
        $transaction->detail = "AI涓浆璋冪敤鎵ｈ垂锛歿$policy->model}";
        $transaction->transaction_data = [
            'source' => 'ai_gateway',
            'request_type' => $requestType,
            'endpoint' => $endpoint,
            'model' => $policy->model,
            'upstream_model' => $policy->upstream_model,
            'billed_amount' => round($amount, 4),
        ];
        $transaction->transaction_type = UserTransaction::TransactionType_AiGateway;
        $transaction->transaction_at = now();
        $transaction->save();
    }

    private function resolveModelPolicy(string $requestType, ?string $model): AiGatewayModelPolicy
    {
        $expectedType = $this->expectedPolicyType($requestType);
        $fallback = $requestType === 'chat'
            ? (string) config('ai_gateway.default_chat_model')
            : (string) config('ai_gateway.default_image_model');

        $model = $model ?: $fallback;
        $policy = AiGatewayModelPolicy::where('model', $model)->first();

        if (!$policy) {
            $catalogItem = $this->configuredModel($model);
            if (!$catalogItem) {
                throw new RuntimeException('Model is not available.');
            }

            if (($catalogItem['type'] ?? null) !== $expectedType) {
                throw new RuntimeException('Model is not available for this endpoint.');
            }

            $policy = $this->createPolicyFromCatalog($catalogItem);
        }

        if ($policy->type !== $expectedType) {
            throw new RuntimeException('Model is not available for this endpoint.');
        }

        if (!$policy->enabled) {
            throw new RuntimeException('Model is disabled.');
        }

        return $policy;
    }

    private function expectedPolicyType(string $requestType): string
    {
        return $requestType === 'chat' ? 'chat' : 'image';
    }

    private function configuredModel(string $model): ?array
    {
        foreach ((array) config('ai_gateway.model_catalog', []) as $item) {
            if (($item['model'] ?? '') === $model) {
                return $item;
            }
        }

        return null;
    }

    private function createPolicyFromCatalog(array $item): AiGatewayModelPolicy
    {
        $type = (string) ($item['type'] ?? 'chat');

        return AiGatewayModelPolicy::create([
            'model' => (string) $item['model'],
            'provider' => (string) ($item['provider'] ?? 'yunwu'),
            'upstream_model' => (string) ($item['upstream_model'] ?? $item['model']),
            'type' => $type,
            'enabled' => (bool) ($item['enabled'] ?? true),
            'input_token_price' => $type === 'chat' ? (float) ($item['input_token_price'] ?? $this->defaultChatInputPrice()) : 0,
            'output_token_price' => $type === 'chat' ? (float) ($item['output_token_price'] ?? $this->defaultChatOutputPrice()) : 0,
            'cached_input_token_price' => $type === 'chat' ? (float) ($item['cached_input_token_price'] ?? $this->defaultChatCachedInputPrice()) : 0,
            'token_price_unit' => $type === 'chat' ? (int) ($item['token_price_unit'] ?? $this->defaultChatTokenPriceUnit()) : 1000000,
            'request_price' => (float) ($item['request_price'] ?? 0),
            'image_price' => $type === 'image' ? (float) ($item['image_price'] ?? config('ai_gateway.default_image_cost', 0.30)) : 0,
            'billing_multiplier' => $type === 'image' ? 1 : (float) ($item['billing_multiplier'] ?? 2),
        ]);
    }

    private function assertModelAllowed(PlatformApiKey $apiKey, AiGatewayUserLimit $limit, string $model): void
    {
        foreach ([$limit->allowed_models, $apiKey->allowed_models] as $allowed) {
            if (is_array($allowed) && count($allowed) > 0 && !in_array($model, $allowed, true)) {
                throw new RuntimeException('Model is not allowed for this API key.');
            }
        }
    }

    private function assertRateLimit(PlatformApiKey $apiKey, Request $request): void
    {
        $limit = max(1, (int) config('ai_gateway.rate_limit_per_minute', 60));
        $cacheKey = 'ai_gateway:rate:'.$apiKey->id.':'.now()->format('YmdHi');
        $count = Cache::increment($cacheKey);
        if ($count === 1) {
            Cache::put($cacheKey, 1, 70);
        }

        if ($count > $limit) {
            throw new RuntimeException('Rate limit exceeded.');
        }
    }

    private function assertQuota(PlatformApiKey $apiKey, AiGatewayUserLimit $limit, string $requestType): void
    {
        if (in_array($requestType, ['image_generation', 'image_edit'], true)) {
            return;
        }

        $daily = AiGatewayDailyCounter::where('user_id', $apiKey->user_id)->whereNull('api_key_id')->where('date', now()->toDateString())->first();
        $monthly = AiGatewayMonthlyCounter::where('user_id', $apiKey->user_id)->whereNull('api_key_id')->where('month', now()->format('Y-m'))->first();
        $keyDaily = AiGatewayDailyCounter::where('user_id', $apiKey->user_id)->where('api_key_id', $apiKey->id)->where('date', now()->toDateString())->first();
        $keyMonthly = AiGatewayMonthlyCounter::where('user_id', $apiKey->user_id)->where('api_key_id', $apiKey->id)->where('month', now()->format('Y-m'))->first();

        if ($limit->daily_limit && ($daily?->request_count ?? 0) >= $limit->daily_limit) {
            throw new RuntimeException('Daily request limit exceeded.');
        }
        if ($limit->monthly_limit && ($monthly?->request_count ?? 0) >= $limit->monthly_limit) {
            throw new RuntimeException('Monthly request limit exceeded.');
        }
        if ($apiKey->daily_limit && ($keyDaily?->request_count ?? 0) >= $apiKey->daily_limit) {
            throw new RuntimeException('API key daily request limit exceeded.');
        }
        if ($apiKey->monthly_limit && ($keyMonthly?->request_count ?? 0) >= $apiKey->monthly_limit) {
            throw new RuntimeException('API key monthly request limit exceeded.');
        }

        if ($requestType !== 'chat') {
            if ($limit->daily_image_limit && ($daily?->image_request_count ?? 0) >= $limit->daily_image_limit) {
                throw new RuntimeException('Daily image limit exceeded.');
            }
            if ($limit->monthly_image_limit && ($monthly?->image_request_count ?? 0) >= $limit->monthly_image_limit) {
                throw new RuntimeException('Monthly image limit exceeded.');
            }
            if ($apiKey->image_generation_limit && ($keyMonthly?->image_request_count ?? 0) >= $apiKey->image_generation_limit) {
                throw new RuntimeException('API key image limit exceeded.');
            }
        }
    }

    private function estimateCost(AiGatewayModelPolicy $policy, ?array $usage): float
    {
        if ($policy->type === 'image') {
            return round($this->imageFlatCost($policy), 4);
        }

        if ($usage && (($usage['prompt_tokens'] ?? 0) || ($usage['completion_tokens'] ?? 0))) {
            $unit = max(1, (int) ($policy->token_price_unit ?: $this->defaultChatTokenPriceUnit()));
            $cachedTokens = $this->cachedTokens($usage);
            $promptTokens = max(0, (int) ($usage['prompt_tokens'] ?? 0) - $cachedTokens);
            $completionTokens = (int) ($usage['completion_tokens'] ?? 0);

            $input = ($promptTokens / $unit) * $this->policyOrDefaultPrice($policy->input_token_price, $this->defaultChatInputPrice());
            $cachedInput = ($cachedTokens / $unit) * $this->policyOrDefaultPrice($policy->cached_input_token_price, $this->defaultChatCachedInputPrice());
            $output = ($completionTokens / $unit) * $this->policyOrDefaultPrice($policy->output_token_price, $this->defaultChatOutputPrice());
            $tokenCost = ($input + $cachedInput + $output) * $this->billingMultiplier($policy);
            if ($tokenCost > 0) {
                return round($tokenCost, 4);
            }
        }

        $upstream = (float) $policy->request_price > 0
            ? (float) $policy->request_price
            : (float) config('ai_gateway.default_chat_cost', 0.01);

        return round($upstream * $this->billingMultiplier($policy), 4);
    }

    private function reserveCost(AiGatewayModelPolicy $policy): float
    {
        if ($policy->type === 'image') {
            return round($this->imageFlatCost($policy), 4);
        }

        $upstream = (float) $policy->request_price > 0
            ? (float) $policy->request_price
            : (float) config('ai_gateway.default_chat_cost', 0.01);

        return round($upstream * $this->billingMultiplier($policy), 4);
    }

    private function billingMultiplier(AiGatewayModelPolicy $policy): float
    {
        return (float) $policy->billing_multiplier > 0 ? (float) $policy->billing_multiplier : 2.0;
    }

    private function imageFlatCost(AiGatewayModelPolicy $policy): float
    {
        if ((float) $policy->image_price > 0) {
            return (float) $policy->image_price;
        }

        if ((float) $policy->request_price > 0) {
            return (float) $policy->request_price;
        }

        return (float) config('ai_gateway.default_image_cost', 0.30);
    }

    private function policyOrDefaultPrice(mixed $policyPrice, float $defaultPrice): float
    {
        return is_numeric($policyPrice) && (float) $policyPrice > 0 ? (float) $policyPrice : $defaultPrice;
    }

    private function defaultChatInputPrice(): float
    {
        return (float) config('ai_gateway.default_chat_input_token_price', 5);
    }

    private function defaultChatCachedInputPrice(): float
    {
        return (float) config('ai_gateway.default_chat_cached_input_token_price', 0.5);
    }

    private function defaultChatOutputPrice(): float
    {
        return (float) config('ai_gateway.default_chat_output_token_price', 30);
    }

    private function defaultChatTokenPriceUnit(): int
    {
        return max(1, (int) config('ai_gateway.default_chat_token_price_unit', 1000000));
    }

    private function defaultIntegration(string $category, ?string $model = null): ?AiApiIntegration
    {
        try {
            return AiApiIntegration::defaultFor($category, $model) ?? AiApiIntegration::defaultFor($category);
        } catch (\Throwable) {
            return null;
        }
    }

    private function imageIntegrationForModel(string $model, AiGatewayModelPolicy $policy): ?AiApiIntegration
    {
        try {
            $preferredProvider = $model === $policy->upstream_model
                ? trim((string) $policy->provider)
                : '';
            $modelCandidates = array_values(array_unique(array_filter([
                $model,
                $policy->model,
                $policy->upstream_model,
            ])));

            $integration = AiApiIntegration::query()
                ->where('category', AiApiIntegration::CATEGORY_IMAGE)
                ->where('enabled', true)
                ->when($preferredProvider !== '', fn ($query) => $query->where('provider', $preferredProvider))
                ->whereHas('models', fn ($query) => $query->whereIn('model', $modelCandidates)
                    ->where('enabled', true)->where('is_default', true))
                ->first();

            if (! $integration) {
                $integration = AiApiIntegration::query()
                    ->where('category', AiApiIntegration::CATEGORY_IMAGE)->where('enabled', true)
                    ->when($preferredProvider !== '', fn ($query) => $query->where('provider', $preferredProvider))
                    ->whereHas('models', fn ($query) => $query->whereIn('model', $modelCandidates)->where('enabled', true))
                    ->first();
            }

            if (! $integration) {
                $integration = AiApiIntegration::query()
                    ->where('category', AiApiIntegration::CATEGORY_IMAGE)->where('enabled', true)
                    ->when($preferredProvider !== '', fn ($query) => $query->where('provider', $preferredProvider))
                    ->whereIn('model', $modelCandidates)
                    ->orderByDesc('is_default')->first();
            }

            if ($integration) {
                return $integration;
            }
        } catch (\Throwable) {
            // Fall through to the configured category default.
        }

        return $this->defaultIntegration(AiApiIntegration::CATEGORY_IMAGE);
    }

    private function imageProviderFallbackKey(?AiApiIntegration $integration): string
    {
        return match (strtolower(trim((string) ($integration?->provider ?? '')))) {
            'toapis' => (string) config('ai_gateway.toapis_api_key', ''),
            'openlux' => (string) config('ai_gateway.openlux_image_api_key', ''),
            'youkou' => (string) config('ai_gateway.youkou_api_key', ''),
            default => (string) config('ai_gateway.yunwu_api_key', ''),
        };
    }

    private function imageRequestOptions(string $url, ?AiApiIntegration $integration, int $timeoutSeconds): array
    {
        $options = [
            'connect_timeout' => 15,
            'timeout' => $timeoutSeconds,
            'curl' => [
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => $timeoutSeconds,
            ],
        ];
        $imageHost = strtolower((string) parse_url($url, PHP_URL_HOST));
        $provider = strtolower(trim((string) ($integration?->provider ?? '')));
        $requiresProxy = in_array($provider, ['yunwu', 'openlux', 'toapis'], true)
            || $imageHost === 'yunwu.ai'
            || str_ends_with($imageHost, '.yunwu.ai')
            || $imageHost === 'openlux.ai'
            || str_ends_with($imageHost, '.openlux.ai')
            || $imageHost === 'toapis.com'
            || str_ends_with($imageHost, '.toapis.com');

        if (! $requiresProxy) {
            return $options;
        }

        $proxy = trim((string) config('ai_gateway.proxy', ''));
        if ($proxy !== '') {
            $options['proxy'] = $proxy;
            $options['curl'][CURLOPT_NOPROXY] = '';
            $options['curl'][CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_1_1;
            $options['curl'][CURLOPT_TCP_KEEPALIVE] = 1;
            $options['curl'][CURLOPT_TCP_KEEPIDLE] = 30;
            $options['curl'][CURLOPT_TCP_KEEPINTVL] = 15;
        } else {
            $options['curl'][CURLOPT_NOPROXY] = $imageHost;
        }

        return $options;
    }

    private function integrationApiKey(?AiApiIntegration $integration, string $fallback): string
    {
        $apiKey = trim((string) ($integration?->api_key ?? ''));

        return $apiKey !== '' ? $apiKey : $fallback;
    }

    private function integrationUrl(?AiApiIntegration $integration, string $fallbackPath, bool $useConfiguredPath = true): string
    {
        $baseUrl = trim((string) ($integration?->base_url ?? ''));
        if ($baseUrl === '') {
            $baseUrl = (string) config('ai_gateway.yunwu_base_url', 'https://api.openlux.ai/v1');
        }

        $path = $useConfiguredPath ? trim((string) ($integration?->endpoint_path ?? '')) : '';
        if ($path === '') {
            $path = $fallbackPath;
        }

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }

    private function shouldSwitchImageModel(Response $response): bool
    {
        if ($response->status() !== 400) {
            return false;
        }

        $body = strtolower($response->body());

        return str_contains($body, 'unknown model')
            || str_contains($body, 'upstream')
            || str_contains($body, 'model_not_found')
            || str_contains($body, '璐熻浇');
    }

    private function imageGenerationBodyForModel(array $payload, string $model, ?AiApiIntegration $integration = null): array
    {
        $body = $payload;
        $body['model'] = $model;

        $isToapisGptImage2 = $model === 'gpt-image-2'
            && strtolower(trim((string) ($integration?->provider ?? ''))) === 'toapis';

        if ($model === 'gpt-image-2' && blank($body['quality'] ?? null)) {
            $body['quality'] = 'auto';
        }

        if ($model === 'gpt-image-2-official' && (blank($body['quality'] ?? null) || $body['quality'] === 'auto')) {
            $body['quality'] = 'medium';
        }

        if (in_array($model, ['gpt-image-2', 'gpt-image-2-official'], true)) {
            unset($body['style'], $body['background']);
        }

        if ($model === 'gpt-image-2-official' || $isToapisGptImage2) {
            $body['model'] = 'gpt-image-2';
            $body['size'] = $this->toapisImageAspectRatio((string) ($body['size'] ?? '1:1'));
            $body['resolution'] = '1k';
        }

        return array_filter(
            $body,
            static fn ($value) => $value !== null && $value !== ''
        );
    }

    private function toapisImageAspectRatio(string $size): string
    {
        return match (strtolower(trim($size))) {
            '1024x1536', '864x1536', '9:16' => '9:16',
            '1536x1024', '1536x864', '16:9' => '16:9',
            '1024x1024', '1:1', 'auto', '' => '1:1',
            default => $size,
        };
    }

    private function completeAsyncImageGenerationIfNeeded(Response $response, ?AiApiIntegration $integration, string $token): Response
    {
        if (!$response->successful()) {
            return $response;
        }

        $data = $response->json();
        $taskId = is_array($data) ? (string) ($data['id'] ?? '') : '';
        $object = is_array($data) ? (string) ($data['object'] ?? '') : '';
        $status = is_array($data) ? (string) ($data['status'] ?? '') : '';

        if ($taskId !== '' && $object === 'generation.task' && $status === 'completed') {
            return $this->normalizeCompletedImageTaskResponse($data, $taskId);
        }

        if ($taskId === '' || $object !== 'generation.task' || !in_array($status, ['pending', 'queued', 'submitted', 'in_progress'], true)) {
            return $response;
        }

        $baseUrl = trim((string) ($integration?->base_url ?? ''));
        if ($baseUrl === '') {
            $baseUrl = (string) config('ai_gateway.toapis_base_url', 'https://toapis.com/v1');
        }
        $statusUrl = rtrim($baseUrl, '/').'/images/generations/'.rawurlencode($taskId);

        $deadline = microtime(true) + 180;
        $this->sleepBeforeImageTaskPoll();
        while (microtime(true) < $deadline) {
            try {
                $poll = Http::timeout(45)
                    ->connectTimeout(15)
                    ->withOptions($this->imageRequestOptions($statusUrl, $integration, 45))
                    ->withToken($token)
                    ->get($statusUrl);
            } catch (\Throwable) {
                $this->sleepBeforeImageTaskPoll();
                continue;
            }

            if (!$poll->successful()) {
                return $poll;
            }

            $task = $poll->json();
            $taskStatus = is_array($task) ? (string) ($task['status'] ?? '') : '';
            if ($taskStatus === 'completed') {
                return $this->normalizeCompletedImageTaskResponse(is_array($task) ? $task : [], $taskId);
            }

            if ($taskStatus === 'failed') {
                return new Response(new PsrResponse(502, ['Content-Type' => 'application/json'], json_encode([
                    'error' => [
                        'code' => data_get($task, 'error.code', 'image_generation_failed'),
                        'message' => data_get($task, 'error.message', 'Image generation task failed.'),
                    ],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
            }

            $this->sleepBeforeImageTaskPoll();
        }

        return new Response(new PsrResponse(504, ['Content-Type' => 'application/json'], json_encode([
            'error' => [
                'code' => 'image_generation_timeout',
                'message' => 'Image generation task timed out.',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
    }

    private function sleepBeforeImageTaskPoll(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        usleep(5000000);
    }

    private function normalizeCompletedImageTaskResponse(array $task, string $taskId): Response
    {
        $images = [];
        $resultItems = (array) data_get($task, 'result.data', []);
        foreach ($resultItems as $item) {
            $url = is_array($item) ? (string) ($item['url'] ?? '') : '';
            if ($url !== '') {
                $images[] = ['url' => $url];
            }
        }

        $directUrl = (string) ($task['url'] ?? '');
        if ($directUrl !== '' && count($images) === 0) {
            $images[] = ['url' => $directUrl];
        }

        return new Response(new PsrResponse(200, ['Content-Type' => 'application/json'], json_encode([
            'data' => $images,
            'task_id' => $taskId,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
    }

    private function cachedTokens(array $usage): int
    {
        $details = $usage['prompt_tokens_details'] ?? [];
        if (is_array($details)) {
            foreach (['cached_tokens', 'cache_read_tokens'] as $key) {
                if (isset($details[$key])) {
                    return max(0, (int) $details[$key]);
                }
            }
        }

        foreach (['cached_tokens', 'cache_read_tokens'] as $key) {
            if (isset($usage[$key])) {
                return max(0, (int) $usage[$key]);
            }
        }

        return 0;
    }

    private function incrementCounters(int $userId, int $apiKeyId, string $requestType, float $billed): void
    {
        foreach ([null, $apiKeyId] as $keyId) {
            $daily = AiGatewayDailyCounter::firstOrCreate(
                ['user_id' => $userId, 'api_key_id' => $keyId, 'date' => now()->toDateString()],
                []
            );
            $monthly = AiGatewayMonthlyCounter::firstOrCreate(
                ['user_id' => $userId, 'api_key_id' => $keyId, 'month' => now()->format('Y-m')],
                []
            );

            foreach ([$daily, $monthly] as $counter) {
                $counter->request_count += 1;
                if ($requestType === 'chat') {
                    $counter->chat_request_count += 1;
                } else {
                    $counter->image_request_count += 1;
                }
                $counter->estimated_cost = (float) $counter->estimated_cost + $billed;
                $counter->billed_amount = (float) $counter->billed_amount + $billed;
                $counter->save();
            }
        }
    }
}
