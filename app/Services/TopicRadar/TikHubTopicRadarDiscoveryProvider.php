<?php

namespace App\Services\TopicRadar;

use App\Models\TopicRadarKeyword;
use App\Models\TopicRadarRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use App\Services\ContentSources\EveryInfraClient;

class TikHubTopicRadarDiscoveryProvider implements TopicRadarDiscoveryProvider
{
    public function __construct(private readonly TopicRadarDiscoveryNormalizer $normalizer) {}

    public function search(TopicRadarRule $rule, TopicRadarKeyword $keyword, string $platform): array
    {
        $everyInfra = app(EveryInfraClient::class);
        if ($everyInfra->configured() && $platform === 'douyin') {
            $items = $everyInfra->call('douyin', 'search', ['keyword' => $keyword->keyword]);
            $discoveries = array_values(array_filter(array_map(
                fn (array $item) => $this->normalizer->normalize($platform, 'keyword', $item),
                is_array($items) && array_is_list($items) ? $items : [],
            )));
            $suggestions = $discoveries ? array_merge(...array_column($discoveries, 'suggested_keywords')) : [];
            return ['discoveries' => $discoveries, 'suggested_keywords' => array_values(array_unique($suggestions))];
        }
        if (! config('services.tikhub.api_key')) {
            throw new RuntimeException('Topic discovery service is not configured.');
        }

        $response = match ($platform) {
            'xiaohongshu' => $this->get('/api/v1/xiaohongshu/app_v2/search_notes', [
                'keyword' => $keyword->keyword,
                'page' => 1,
                'sort_type' => config('topic_radar.discovery.xiaohongshu.sort_type', 'general'),
                'note_type' => config('topic_radar.discovery.xiaohongshu.note_type', '不限'),
                'time_filter' => config('topic_radar.discovery.xiaohongshu.time_filter', '不限'),
            ]),
            'douyin' => $this->post('/api/v1/douyin/search/fetch_video_search_v2', [
                'keyword' => $keyword->keyword,
                'cursor' => 0,
                'sort_type' => (string) config('topic_radar.discovery.douyin.sort_type', '0'),
                'publish_time' => $this->publishWindow($rule),
                'filter_duration' => '0',
                'content_type' => '0',
                'search_id' => '',
                'backtrace' => '',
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

        $discoveries = array_values(array_filter(array_map(
            fn (array $item) => $this->normalizer->normalize($platform, 'keyword', $item),
            $this->items($platform, $response),
        ), static fn (?array $item) => $item !== null));
        $suggestedKeywords = $discoveries === [] ? [] : array_merge(...array_map(
            fn (array $discovery) => $discovery['suggested_keywords'],
            $discoveries,
        ));

        return [
            'discoveries' => $discoveries,
            'suggested_keywords' => array_values(array_unique($suggestedKeywords)),
        ];
    }

    private function publishWindow(TopicRadarRule $rule): string
    {
        return $rule->lookback_days <= 1 ? '1' : '7';
    }

    private function items(string $platform, array $response): array
    {
        $paths = match ($platform) {
            'xiaohongshu' => ['notes', 'items', 'data.notes', 'data.items'],
            'douyin' => [],
            'wechat' => ['items', 'list', 'results', 'data.items', 'data.list', 'data.results'],
        };
        $data = $response['data'] ?? [];

        if ($platform === 'douyin') {
            return array_values(array_filter(array_map(
                fn (mixed $businessData) => data_get($businessData, 'data.aweme_info'),
                data_get($data, 'business_data', []),
            ), 'is_array'));
        }

        foreach ($paths as $path) {
            $items = data_get($data, $path);
            if (is_array($items) && array_is_list($items)) {
                if ($platform === 'xiaohongshu') {
                    return array_values(array_filter(array_map(function ($item) {
                        if (!is_array($item)) return null;
                        $note = is_array($item['note'] ?? null) ? $item['note'] : $item;
                        $id = $note['id'] ?? $note['note_id'] ?? null;
                        if (is_string($id) && $id !== '' && empty($note['share_url']) && empty($note['note_url'])) {
                            $note['note_url'] = 'https://www.xiaohongshu.com/explore/'.rawurlencode($id);
                            if (!empty($note['xsec_token'])) $note['note_url'] .= '?xsec_token='.rawurlencode((string) $note['xsec_token']).'&xsec_source=pc_search';
                        }
                        return $note;
                    }, $items), 'is_array'));
                }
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
        try {
            $request = Http::acceptJson()
                ->withToken((string) config('services.tikhub.api_key'))
                ->timeout((int) config('topic_radar.discovery.request_timeout', 35))
                ->retry(max(1, (int) config('topic_radar.discovery.request_retries', 1) + 1), (int) config('topic_radar.discovery.retry_sleep_ms', 400),
                    static fn ($exception) => $exception instanceof ConnectionException || ($exception instanceof RequestException && $exception->response->serverError()), throw: false);
            $response = $method === 'get'
                ? $request->get($this->url($path), $data)
                : $request->post($this->url($path), $data);
        } catch (ConnectionException) {
            throw new RuntimeException('Topic discovery search is temporarily unavailable.');
        }

        $body = $response->json() ?: [];
        if ($response->status() === 402 || (int) data_get($body, 'detail.code', $body['code'] ?? 0) === 402) throw new TopicRadarBalanceException();
        if ($response->successful() && (int) ($body['code'] ?? 200) === 200) {
            return $body;
        }

        throw new RuntimeException('Topic discovery search is temporarily unavailable.');
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.tikhub.base_url'), '/').$path;
    }
}
