<?php

namespace App\Services\ContentSources;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class DailyHotTrendDiscoveryService
{
    public function fetch(array $source, bool $refresh = false): array
    {
        $route = $this->route($source);
        $request = Http::acceptJson()
            ->connectTimeout(6)
            ->timeout(12)
            ->retry(1, 300, throw: false);

        if ($proxy = $this->proxy()) {
            $request = $request->withOptions(['proxy' => $proxy]);
        }

        try {
            $response = $request->get($this->url($route), $this->query($route, $refresh));
        } catch (ConnectionException) {
            throw new RuntimeException('当前热榜数据源连接失败，已保留上一次成功结果。');
        }

        return $this->normalize($response);
    }

    /**
     * Fetch independent lists concurrently so one slow platform does not block all cards.
     *
     * @return array<string, array{result?: array, error?: string}>
     */
    public function fetchMany(array $sources, bool $refresh = false): array
    {
        if ($sources === []) {
            return [];
        }

        try {
            $responses = Http::pool(function (Pool $pool) use ($sources, $refresh) {
                $requests = [];
                foreach ($sources as $key => $source) {
                    $request = $pool->as((string) $key)
                        ->acceptJson()
                        ->connectTimeout(6)
                        ->timeout(12);

                    if ($proxy = $this->proxy()) {
                        $request = $request->withOptions(['proxy' => $proxy]);
                    }

                    $requests[] = $request->get(
                        $this->url($this->route($source)),
                        $this->query($this->route($source), $refresh)
                    );
                }

                return $requests;
            });
        } catch (Throwable) {
            return collect($sources)->mapWithKeys(fn ($source, $key) => [
                $key => ['error' => '当前热榜数据源连接失败，已保留上一次成功结果。'],
            ])->all();
        }

        $results = [];
        foreach ($sources as $key => $source) {
            $response = $responses[$key] ?? null;
            if (! $response instanceof Response) {
                $results[$key] = ['error' => '当前平台热榜暂时读取失败，已保留上一次成功结果。'];
                continue;
            }

            try {
                $results[$key] = ['result' => $this->normalize($response)];
            } catch (RuntimeException $exception) {
                $results[$key] = ['error' => $exception->getMessage()];
            }
        }

        return $results;
    }

    private function normalize(Response $response): array
    {
        $body = $response->json();
        $isDailyHot = (int) ($body['code'] ?? 500) === 200;
        $isGrassHot = ($body['success'] ?? false) === true;
        if (! $response->successful() || ! is_array($body) || (! $isDailyHot && ! $isGrassHot)) {
            throw new RuntimeException('当前平台热榜暂时读取失败，已保留上一次成功结果。');
        }

        return [
            'updated_at' => $body['updateTime'] ?? $body['update_time'] ?? null,
            'items' => collect($body['data'] ?? [])
                ->filter(fn ($item) => is_array($item) && trim((string) ($item['title'] ?? '')) !== '')
                ->values()
                ->map(fn (array $item, int $index) => [
                    'external_id' => (string) ($item['id'] ?? $item['index'] ?? ''),
                    'rank' => (int) ($item['index'] ?? ($index + 1)),
                    'title' => (string) $item['title'],
                    'summary' => (string) ($item['desc'] ?? ''),
                    'heat' => $item['hot'] ?? null,
                    'heat_label' => $item['hot'] ?? null,
                    'url' => (string) ($item['url'] ?? $item['mobileUrl'] ?? $item['mobilUrl'] ?? ''),
                ])
                ->all(),
        ];
    }

    private function route(array $source): string
    {
        $route = trim((string) ($source['route'] ?? $source['platform'] ?? ''));
        if ($route === '') {
            throw new RuntimeException('热榜数据源缺少平台路由。');
        }

        return $route;
    }

    private function url(string $route): string
    {
        $baseUrl = rtrim((string) config('content_trends.dailyhot_base_url'), '/');

        return config('content_trends.dailyhot_driver') === 'grasshot'
            ? $baseUrl
            : $baseUrl.'/'.$route;
    }

    private function query(string $route, bool $refresh): array
    {
        if (config('content_trends.dailyhot_driver') === 'grasshot') {
            return ['type' => $route];
        }

        return ['limit' => 30, 'cache' => $refresh ? 'false' : 'true'];
    }

    private function proxy(): ?string
    {
        $proxy = trim((string) config('content_trends.dailyhot_proxy', ''));

        return $proxy === '' ? null : $proxy;
    }
}
