<?php

namespace App\Services\ContentSources;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TikHubTrendDiscoveryService
{
    public function fetch(string $platform, string $listType = 'hot'): array
    {
        $key = "tikhub:trends:{$platform}:{$listType}";
        return Cache::remember($key, now()->addMinutes(10), fn () => $this->requestAndMap($platform, $listType));
    }

    public function refresh(string $platform, string $listType = 'hot'): array
    {
        Cache::forget("tikhub:trends:{$platform}:{$listType}");
        return $this->fetch($platform, $listType);
    }

    private function requestAndMap(string $platform, string $listType): array
    {
        if (!config('services.tikhub.api_key')) {
            throw new RuntimeException('热点服务暂未配置，请联系开发者完成配置后再试。');
        }

        [$path, $query] = match ($platform) {
            'xiaohongshu' => $listType === 'inspiration'
                ? ['/api/v1/xiaohongshu/app_v2/get_creator_hot_inspiration_feed', ['cursor' => '']]
                : ['/api/v1/xiaohongshu/web_v3/fetch_hot_list', []],
            'douyin' => match ($listType) {
                'rising' => ['/api/v1/douyin/creator/fetch_creator_hot_spot_billboard', ['billboard_tag' => '0', 'hot_search_type' => 3]],
                'search' => ['/api/v1/douyin/app/v3/fetch_hot_search_list', ['board_type' => '0']],
                default => ['/api/v1/douyin/web/fetch_hot_search_result', []],
            },
            default => throw new RuntimeException('暂不支持该平台的热点榜。'),
        };

        try {
            $response = Http::acceptJson()
                ->withToken((string) config('services.tikhub.api_key'))
                ->timeout(35)
                ->retry(2, 400, throw: false)
                ->get(rtrim((string) config('services.tikhub.base_url'), '/').$path, $query);
        } catch (ConnectionException) {
            throw new RuntimeException('热点服务暂时无法连接，请稍后再试。');
        }

        $body = $response->json() ?: [];
        if (!$response->successful() || (int) ($body['code'] ?? 200) !== 200) {
            throw new RuntimeException('当前热点榜暂时无法读取，请稍后刷新。');
        }

        $items = $this->findList($body['data'] ?? []);
        return [
            'platform' => $platform,
            'list_type' => $listType,
            'updated_at' => now()->toDateTimeString(),
            'items' => collect($items)->map(fn (array $item, int $index) => $this->mapItem($item, $index + 1))->values()->all(),
        ];
    }

    private function findList(mixed $data): array
    {
        if (!is_array($data)) return [];
        if (array_is_list($data)) return array_values(array_filter($data, 'is_array'));
        foreach (['items', 'list', 'word_list', 'hot_list', 'data', 'trending_list'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                $found = $this->findList($data[$key]);
                if ($found !== []) return $found;
            }
        }
        foreach ($data as $value) {
            if (is_array($value)) {
                $found = $this->findList($value);
                if ($found !== []) return $found;
            }
        }
        return [];
    }

    private function mapItem(array $item, int $fallbackRank): array
    {
        $title = $this->first($item, ['word', 'title', 'name', 'keyword', 'query', 'hot_word', 'topic_name', 'sentence']);
        return [
            'rank' => (int) ($this->first($item, ['rank', 'position', 'hot_rank', 'index']) ?: $fallbackRank),
            'title' => is_scalar($title) ? (string) $title : '未命名热点',
            'summary' => (string) ($this->first($item, ['summary', 'desc', 'description', 'content', 'word_desc']) ?: ''),
            'heat' => $this->first($item, ['hot_value', 'hot', 'score', 'heat', 'hot_score', 'view_count', 'search_count']),
            'trend' => (string) ($this->first($item, ['trend', 'label', 'tag', 'word_type']) ?: ''),
            'url' => (string) ($this->first($item, ['link', 'url', 'topic_url', 'schema', 'share_url']) ?: ''),
            'raw' => $item,
        ];
    }

    private function first(array $data, array $paths): mixed
    {
        foreach ($paths as $path) {
            $value = data_get($data, $path);
            if ($value !== null && $value !== '') return $value;
        }
        return null;
    }
}
