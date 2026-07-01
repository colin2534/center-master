<?php

namespace App\Services\Workflow;

use App\Models\AiGatewayModelPolicy;

class YunwuBilling
{
    public function chat(string $model, array $usage = [], array $responseData = []): array
    {
        return $this->bill('chat', $model, $usage, $responseData);
    }

    public function image(string $model, array $responseData = []): array
    {
        $usage = data_get($responseData, 'usage', []);

        return $this->bill('image', $model, is_array($usage) ? $usage : [], $responseData);
    }

    public function combine(array $items): array
    {
        $items = array_values(array_filter($items, fn ($item) => is_array($item)));

        return [
            'type' => 'combined',
            'items' => $items,
            'upstream_cost' => round(array_sum(array_map(fn ($item) => (float) ($item['upstream_cost'] ?? 0), $items)), 4),
            'billable_cost' => round(array_sum(array_map(fn ($item) => (float) ($item['billable_cost'] ?? 0), $items)), 4),
            'total_tokens' => array_sum(array_map(fn ($item) => (int) data_get($item, 'usage.total_tokens', 0), $items)),
        ];
    }

    public function minimumChargeForWorkflow(array $workflowConfig, array $normalizedInput = []): float
    {
        $provider = (string) ($workflowConfig['provider'] ?? '');

        if ($provider === 'yunwu_image') {
            $model = (string) ($workflowConfig['image_model'] ?? config('center.workflow.yunwu.image_model', 'gpt-image-2'));

            return $this->minimumCharge('image', $model);
        }

        if (in_array($provider, ['yunwu_chat', 'yunwu_moments', 'yunwu_xiaohongshu', 'yunwu_xianyu', 'yunwu_wechat_article'], true)) {
            $model = (string) ($workflowConfig['model'] ?? config('center.workflow.yunwu.chat_model', 'gpt-5.5'));
            $charge = $this->minimumCharge('chat', $model);

            if (in_array($provider, ['yunwu_moments', 'yunwu_xiaohongshu'], true) && $this->isTruthy($normalizedInput['is_need_image'] ?? false)) {
                $imageModel = (string) ($workflowConfig['image_model'] ?? config('center.workflow.yunwu.image_model', 'gpt-image-2'));
                $charge += $this->minimumCharge('image', $imageModel);
            }

            return round($charge, 4);
        }

        return max(0, (float) ($workflowConfig['base_fee'] ?? 0));
    }

    public function minimumCharge(string $type, string $model): float
    {
        $policy = $this->resolvePolicy($type, $model);
        $upstream = $type === 'image'
            ? $this->policyImageUpstreamCost($policy)
            : $this->policyChatUpstreamCost($policy, []);

        return round($type === 'image' ? $upstream : $upstream * $this->multiplier($policy), 4);
    }

    public function policyFor(string $type, string $model): AiGatewayModelPolicy
    {
        return $this->resolvePolicy($type, $model);
    }

    private function bill(string $type, string $model, array $usage, array $responseData): array
    {
        $policy = $this->resolvePolicy($type, $model);
        if ($type === 'image') {
            $upstreamCost = $this->policyImageUpstreamCost($policy);

            return [
                'type' => $type,
                'model' => $model,
                'policy_model' => $policy->model,
                'source' => 'model_policy',
                'usage' => $usage,
                'upstream_cost' => round($upstreamCost, 4),
                'billing_multiplier' => 1,
                'billable_cost' => round($upstreamCost, 4),
            ];
        }

        $source = 'response';
        $upstreamCost = $this->extractResponseCost($responseData, $usage);

        if ($upstreamCost === null) {
            $source = 'model_policy';
            $upstreamCost = $type === 'image'
                ? $this->policyImageUpstreamCost($policy)
                : $this->policyChatUpstreamCost($policy, $usage);
        }

        $multiplier = $this->multiplier($policy);

        return [
            'type' => $type,
            'model' => $model,
            'policy_model' => $policy->model,
            'source' => $source,
            'usage' => $usage,
            'upstream_cost' => round($upstreamCost, 4),
            'billing_multiplier' => $multiplier,
            'billable_cost' => round($upstreamCost * $multiplier, 4),
        ];
    }

    private function resolvePolicy(string $type, string $model): AiGatewayModelPolicy
    {
        $policy = AiGatewayModelPolicy::where('model', $model)->first();

        if (! $policy) {
            $policy = AiGatewayModelPolicy::where('type', $type)
                ->where(function ($query) {
                    $query->where('request_price', '>', 0)
                        ->orWhere('image_price', '>', 0)
                        ->orWhere('input_token_price', '>', 0)
                        ->orWhere('output_token_price', '>', 0);
                })
                ->orderByDesc('updated_at')
                ->first();
        }

        if ($policy) {
            return $policy;
        }

        return AiGatewayModelPolicy::create([
            'model' => $model,
            'provider' => 'yunwu',
            'upstream_model' => $model,
            'type' => $type,
            'enabled' => true,
            'input_token_price' => $type === 'chat' ? $this->defaultChatInputPrice() : 0,
            'output_token_price' => $type === 'chat' ? $this->defaultChatOutputPrice() : 0,
            'cached_input_token_price' => $type === 'chat' ? $this->defaultChatCachedInputPrice() : 0,
            'token_price_unit' => $type === 'chat' ? $this->defaultChatTokenPriceUnit() : 1000000,
            'request_price' => $type === 'chat' ? 0 : 0,
            'image_price' => $type === 'image' ? (float) config('ai_gateway.default_image_cost', 0.30) : 0,
            'billing_multiplier' => $type === 'image' ? 1 : 2,
        ]);
    }

    private function extractResponseCost(array $responseData, array $usage): ?float
    {
        $paths = [
            'usage.cost',
            'usage.total_cost',
            'usage.actual_cost',
            'usage.billed_amount',
            'billing.cost',
            'billing.total_cost',
            'cost',
            'total_cost',
            'actual_cost',
            'billed_amount',
        ];

        foreach ($paths as $path) {
            $value = data_get($responseData, $path);
            if (is_numeric($value) && (float) $value > 0) {
                return (float) $value;
            }
        }

        $promptCost = data_get($usage, 'prompt_cost');
        $completionCost = data_get($usage, 'completion_cost');
        if (is_numeric($promptCost) || is_numeric($completionCost)) {
            return max(0, (float) $promptCost + (float) $completionCost);
        }

        return null;
    }

    private function policyChatUpstreamCost(AiGatewayModelPolicy $policy, array $usage): float
    {
        if (($usage['prompt_tokens'] ?? 0) || ($usage['completion_tokens'] ?? 0)) {
            $unit = max(1, (int) ($policy->token_price_unit ?: $this->defaultChatTokenPriceUnit()));
            $cachedTokens = $this->cachedTokens($usage);
            $promptTokens = max(0, (int) ($usage['prompt_tokens'] ?? 0) - $cachedTokens);
            $completionTokens = (int) ($usage['completion_tokens'] ?? 0);
            $inputCost = ($promptTokens / $unit) * $this->policyOrDefaultPrice($policy->input_token_price, $this->defaultChatInputPrice());
            $cachedCost = ($cachedTokens / $unit) * $this->policyOrDefaultPrice($policy->cached_input_token_price, $this->defaultChatCachedInputPrice());
            $outputCost = ($completionTokens / $unit) * $this->policyOrDefaultPrice($policy->output_token_price, $this->defaultChatOutputPrice());
            $tokenCost = $inputCost + $cachedCost + $outputCost;

            if ($tokenCost > 0) {
                return round($tokenCost, 4);
            }
        }

        return (float) $policy->request_price > 0
            ? (float) $policy->request_price
            : (float) config('ai_gateway.default_chat_cost', 0.01);
    }

    private function policyImageUpstreamCost(AiGatewayModelPolicy $policy): float
    {
        if ((float) $policy->image_price > 0) {
            return (float) $policy->image_price;
        }

        if ((float) $policy->request_price > 0) {
            return (float) $policy->request_price;
        }

        return (float) config('ai_gateway.default_image_cost', 0.30);
    }

    private function multiplier(AiGatewayModelPolicy $policy): float
    {
        return (float) $policy->billing_multiplier > 0 ? (float) $policy->billing_multiplier : 2.0;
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
}
