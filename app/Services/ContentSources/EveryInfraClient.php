<?php

namespace App\Services\ContentSources;

use App\Models\AiApiIntegration;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class EveryInfraClient
{
    public function configured(): bool
    {
        $integration = AiApiIntegration::defaultFor('social_data');
        return $integration && $integration->provider === 'everyinfra' && filled($integration->api_key);
    }

    public function call(string $platform, string $action, array $params): mixed
    {
        $integration = AiApiIntegration::requireDefault('social_data');
        if ($integration->provider !== 'everyinfra') throw new RuntimeException('社交平台数据服务配置无效。');
        $response = Http::acceptJson()->withToken((string) $integration->api_key)
            ->connectTimeout(15)->timeout(85)
            ->post(rtrim($integration->base_url, '/').'/api/v1/social', compact('platform', 'action', 'params'));
        if ($response->status() === 402) throw new RuntimeException('EveryInfra 余额不足，请充值后重试。');
        if (! $response->successful()) throw new RuntimeException('EveryInfra 数据采集失败，请检查服务配置和接口状态。');
        return $response->json('results') ?? [];
    }
}
