<?php

namespace App\Services\ContentSources;

use App\Models\ContentTrendSnapshot;
use RuntimeException;

class ContentTrendDashboardService
{
    public function dashboard(bool $refresh = false, array $platforms = []): array
    {
        $sources = $this->sources($platforms);
        $pendingSources = array_filter(
            $sources,
            fn (array $source, string $key) => $refresh || $this->isStale($key),
            ARRAY_FILTER_USE_BOTH
        );
        $errors = [];

        $dailyHotSources = array_filter(
            $pendingSources,
            fn (array $source) => ($source['provider'] ?? '') !== 'tikhub'
        );
        $dailyHotResults = app(DailyHotTrendDiscoveryService::class)->fetchMany($dailyHotSources, $refresh);
        foreach ($dailyHotResults as $key => $payload) {
            if (isset($payload['error'])) {
                $errors[$key] = $payload['error'];
                continue;
            }

            $this->record($sources[$key], $payload['result']);
        }

        foreach ($pendingSources as $key => $source) {
            if (($source['provider'] ?? '') !== 'tikhub') {
                continue;
            }

            try {
                $this->record($source, $this->fetchTikHub($source, $refresh));
            } catch (RuntimeException $exception) {
                $errors[$key] = $exception->getMessage();
            }
        }

        return $this->readDashboard($sources, $errors);
    }

    private function fetchTikHub(array $source, bool $refresh): array
    {
        $result = $refresh
            ? app(TikHubTrendDiscoveryService::class)->refresh($source['platform'], $source['list_type'] ?? 'hot')
            : app(TikHubTrendDiscoveryService::class)->fetch($source['platform'], $source['list_type'] ?? 'hot');

        return [
            'updated_at' => $result['updated_at'] ?? null,
            'items' => collect($result['items'] ?? [])->map(fn (array $item) => [
                'external_id' => (string) data_get($item, 'raw.id', ''),
                'rank' => (int) ($item['rank'] ?? 0),
                'title' => (string) ($item['title'] ?? ''),
                'summary' => (string) ($item['summary'] ?? ''),
                'heat' => $item['heat'] ?? null,
                'heat_label' => $item['heat'] ?? null,
                'url' => (string) ($item['url'] ?? ''),
            ])->all(),
        ];
    }

    private function record(array $source, array $result): void
    {
        app(ContentTrendRecorder::class)->record(
            $source,
            $result['items'],
            now(),
            $result['updated_at'] ?? null
        );
    }

    private function readDashboard(array $sources, array $errors): array
    {
        $groupLabels = (array) config('content_trends.groups', []);
        $groups = [];
        $allTopicIds = [];
        $risingTopicIds = [];
        $keywordHitTopics = [];
        $crossPlatformTopics = [];
        $latestUpdate = null;

        foreach ($sources as $key => $source) {
            $snapshot = ContentTrendSnapshot::query()
                ->where('source_key', $key)
                ->where('status', 'completed')
                ->latest('captured_at')
                ->first();
            $items = [];

            if ($snapshot) {
                $snapshot->load(['entries' => fn ($query) => $query->with('topic')->orderBy('rank')]);
                $latestUpdate = $latestUpdate === null || $snapshot->captured_at->gt($latestUpdate)
                    ? $snapshot->captured_at
                    : $latestUpdate;
                $items = $snapshot->entries
                    ->take((int) config('content_trends.card_item_limit', 10))
                    ->map(function ($entry) use (&$allTopicIds, &$risingTopicIds, &$keywordHitTopics, &$crossPlatformTopics) {
                        $topic = $entry->topic;
                        $allTopicIds[] = $topic->id;
                        if ((int) $entry->rank_delta > 0) {
                            $risingTopicIds[] = $topic->id;
                        }
                        if (count($topic->keyword_groups ?? []) > 0) {
                            $keywordHitTopics[] = $topic->id;
                        }
                        if ((int) $topic->platform_count > 1) {
                            $crossPlatformTopics[] = $topic->id;
                        }

                        return [
                            'id' => $entry->id,
                            'topic_id' => $topic->id,
                            'rank' => (int) $entry->rank,
                            'previous_rank' => $entry->previous_rank === null ? null : (int) $entry->previous_rank,
                            'rank_delta' => $entry->rank_delta === null ? null : (int) $entry->rank_delta,
                            'title' => $entry->title,
                            'summary' => $entry->summary ?? '',
                            'url' => $entry->url ?? '',
                            'heat' => $entry->heat_value === null ? null : (float) $entry->heat_value,
                            'heat_label' => $entry->heat_label,
                            'duration_minutes' => (int) round(max(0, $topic->first_seen_at->diffInMinutes($topic->last_seen_at))),
                            'platform_count' => (int) $topic->platform_count,
                            'cross_platform_score' => (float) $topic->cross_platform_score,
                            'keyword_groups' => $topic->keyword_groups ?? [],
                            'keywords' => $topic->keywords ?? [],
                        ];
                    })
                    ->values()
                    ->all();
            }

            $groupKey = (string) ($source['group'] ?? 'general');
            $groups[$groupKey] ??= [
                'key' => $groupKey,
                'label' => (string) ($groupLabels[$groupKey] ?? $groupKey),
                'cards' => [],
            ];
            $groups[$groupKey]['cards'][] = [
                'key' => $key,
                'platform' => $source['platform'],
                'title' => $source['title'],
                'list_label' => $source['list_label'] ?? '热榜',
                'updated_at' => $snapshot?->captured_at?->toDateTimeString(),
                'error' => $errors[$key] ?? ($snapshot ? '' : '暂时没有可用榜单数据'),
                'items' => $items,
            ];
        }

        return [
            'updated_at' => $latestUpdate?->toDateTimeString(),
            'groups' => array_values($groups),
            'keyword_groups' => array_keys((array) config('content_trends.keyword_groups', [])),
            'stats' => [
                'active_topics' => count(array_unique($allTopicIds)),
                'rising_topics' => count(array_unique($risingTopicIds)),
                'cross_platform_topics' => count(array_unique($crossPlatformTopics)),
                'keyword_hit_topics' => count(array_unique($keywordHitTopics)),
            ],
        ];
    }

    private function sources(array $platforms): array
    {
        $sources = (array) config('content_trends.sources', []);
        foreach ($sources as $key => &$source) {
            $source['key'] = $key;
        }
        unset($source);

        if ($platforms === []) {
            return $sources;
        }

        return array_filter(
            $sources,
            fn (array $source, string $key) => in_array($key, $platforms, true)
                || in_array($source['platform'] ?? '', $platforms, true),
            ARRAY_FILTER_USE_BOTH
        );
    }

    private function isStale(string $sourceKey): bool
    {
        $snapshot = ContentTrendSnapshot::query()
            ->where('source_key', $sourceKey)
            ->where('status', 'completed')
            ->latest('captured_at')
            ->first();
        if (! $snapshot) {
            return true;
        }

        return $snapshot->captured_at->lt(now()->subMinutes((int) config('content_trends.stale_minutes', 30)));
    }
}
