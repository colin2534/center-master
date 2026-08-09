<?php

namespace App\Services\TopicRadar;

use App\Models\TopicRadarKeyword;
use App\Models\TopicRadarRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TikHubTopicRadarDiscoveryProvider implements TopicRadarDiscoveryProvider
{
    public function __construct(private readonly TopicRadarDiscoveryNormalizer $normalizer) {}

    public function search(TopicRadarRule $rule, TopicRadarKeyword $keyword, string $platform): array
    {
        if (! config('services.tikhub.api_key')) {
            throw new RuntimeException('Topic discovery service is not configured.');
        }

        $response = match ($platform) {
            'xiaohongshu' => $this->get('/api/v1/xiaohongshu/app_v2/search_notes', [
                'keyword' => $keyword->keyword,
                'page' => 1,
                'sort' => config('topic_radar.discovery.xiaohongshu.sort', 'general'),
                'time_filter' => config('topic_radar.discovery.xiaohongshu.time_filter', 'all'),
            ]),
            'douyin' => $this->post('/api/v1/douyin/search/fetch_video_search_v2', [
                'keyword' => $keyword->keyword,
                'cursor' => 0,
                'sort_type' => (int) config('topic_radar.discovery.douyin.sort_type', 0),
                'publish_time' => $this->publishWindow($rule),
                'search_id' => '',
            ]),
            'wechat' => $this->post('/api/v1/wechat_search/v2/fetch_search', [
                'keyword' => $keyword->keyword,
                'business_type' => 'article',
                'sort' => (int) config('topic_radar.discovery.wechat.sort', 0),
                'publish_time' => $this->publishWindow($rule),
                'offset' => 0,
                'cursor' => '',
                'raw' => false,
            ]),
            default => throw new RuntimeException('Unsupported topic discovery platform.'),
        };

        $discoveries = array_map(
            fn (array $item) => $this->normalizer->normalize($platform, 'keyword', $item),
            $this->items($platform, $response),
        );
        $suggestedKeywords = $discoveries === [] ? [] : array_merge(...array_map(
            fn (array $discovery) => $discovery['suggested_keywords'],
            $discoveries,
        ));

        return [
            'discoveries' => $discoveries,
            'suggested_keywords' => array_values(array_unique($suggestedKeywords)),
        ];
    }

    private function publishWindow(TopicRadarRule $rule): int
    {
        return $rule->lookback_days <= 1 ? 1 : 7;
    }

    private function items(string $platform, array $response): array
    {
        $paths = match ($platform) {
            'xiaohongshu' => ['notes', 'items', 'data.notes', 'data.items'],
            'douyin' => ['aweme_list', 'items', 'data.aweme_list', 'data.items'],
            'wechat' => ['items', 'list', 'results', 'data.items', 'data.list', 'data.results'],
        };
        $data = $response['data'] ?? [];

        foreach ($paths as $path) {
            $items = data_get($data, $path);
            if (is_array($items) && array_is_list($items)) {
                return array_values(array_filter($items, 'is_array'));
            }
        }

        return [];
    }

    private function get(string $path, array $query): array
    {
        return $this->request('get', $path, $query);
    }

    private function post(string $path, array $payload): array
    {
        return $this->request('post', $path, $payload);
    }

    private function request(string $method, string $path, array $data): array
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $request = Http::acceptJson()
                    ->withToken((string) config('services.tikhub.api_key'))
                    ->timeout(35)
                    ->retry(2, 400, throw: false);
                $response = $method === 'get'
                    ? $request->get($this->url($path), $data)
                    : $request->post($this->url($path), $data);
            } catch (ConnectionException) {
                if ($attempt < 2) {
                    usleep(400000 * ($attempt + 1));

                    continue;
                }
                break;
            }

            $body = $response->json() ?: [];
            if ($response->successful() && (int) ($body['code'] ?? 200) === 200) {
                return $body;
            }

            if ($attempt < 2) {
                usleep(400000 * ($attempt + 1));
            }
        }

        throw new RuntimeException('Topic discovery search is temporarily unavailable.');
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.tikhub.base_url'), '/').$path;
    }
}
