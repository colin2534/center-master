<?php

namespace App\Services\ContentSources;

use App\Models\ContentTrendEntry;
use App\Models\ContentTrendSnapshot;
use App\Models\ContentTrendTopic;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ContentTrendRecorder
{
    public function record(array $source, array $items, Carbon $capturedAt, mixed $upstreamUpdatedAt = null): ContentTrendSnapshot
    {
        return DB::transaction(function () use ($source, $items, $capturedAt, $upstreamUpdatedAt) {
            $snapshot = ContentTrendSnapshot::query()->create([
                'provider' => (string) ($source['provider'] ?? 'unknown'),
                'source_key' => (string) ($source['key'] ?? $source['platform']),
                'platform' => (string) $source['platform'],
                'list_type' => (string) ($source['list_type'] ?? 'hot'),
                'source_title' => (string) $source['title'],
                'group_key' => (string) ($source['group'] ?? 'general'),
                'status' => 'completed',
                'item_count' => count($items),
                'upstream_updated_at' => $this->parseDate($upstreamUpdatedAt),
                'captured_at' => $capturedAt,
            ]);

            $topicIds = [];
            foreach (array_values($items) as $index => $item) {
                $title = trim((string) ($item['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                $canonicalKey = hash('sha256', $this->normalizeTitle($title));
                [$keywordGroups, $keywords] = $this->matchKeywords($title.' '.(string) ($item['summary'] ?? ''));
                $rank = max(1, (int) ($item['rank'] ?? ($index + 1)));
                $topic = ContentTrendTopic::query()->firstOrCreate(
                    ['canonical_key' => $canonicalKey],
                    [
                        'title' => $title,
                        'first_seen_at' => $capturedAt,
                        'last_seen_at' => $capturedAt,
                        'appearance_count' => 0,
                        'platform_count' => 1,
                        'best_rank' => $rank,
                        'cross_platform_score' => 0,
                        'keyword_groups' => [],
                        'keywords' => [],
                    ]
                );

                $previous = ContentTrendEntry::query()
                    ->where('content_trend_topic_id', $topic->id)
                    ->where('platform', $source['platform'])
                    ->where('list_type', $source['list_type'] ?? 'hot')
                    ->latest('captured_at')
                    ->first();

                ContentTrendEntry::query()->create([
                    'content_trend_snapshot_id' => $snapshot->id,
                    'content_trend_topic_id' => $topic->id,
                    'platform' => (string) $source['platform'],
                    'list_type' => (string) ($source['list_type'] ?? 'hot'),
                    'external_id' => $this->nullableString($item['external_id'] ?? null),
                    'title' => $title,
                    'summary' => $this->nullableString($item['summary'] ?? null),
                    'url' => $this->nullableString($item['url'] ?? null),
                    'rank' => $rank,
                    'previous_rank' => $previous?->rank,
                    'rank_delta' => $previous ? ((int) $previous->rank - $rank) : null,
                    'heat_value' => $this->numericHeat($item['heat'] ?? null),
                    'heat_label' => $this->nullableString($item['heat_label'] ?? $item['heat'] ?? null),
                    'keyword_groups' => $keywordGroups,
                    'keywords' => $keywords,
                    'captured_at' => $capturedAt,
                ]);

                $topic->forceFill([
                    'title' => $title,
                    'last_seen_at' => $capturedAt,
                    'appearance_count' => (int) $topic->appearance_count + 1,
                    'best_rank' => $topic->best_rank === null ? $rank : min((int) $topic->best_rank, $rank),
                    'keyword_groups' => $this->mergeValues($topic->keyword_groups, $keywordGroups),
                    'keywords' => $this->mergeValues($topic->keywords, $keywords),
                ])->save();
                $topicIds[] = $topic->id;
            }

            foreach (array_unique($topicIds) as $topicId) {
                $this->refreshTopicScore((int) $topicId);
            }

            return $snapshot->fresh('entries.topic');
        });
    }

    private function refreshTopicScore(int $topicId): void
    {
        $topic = ContentTrendTopic::query()->findOrFail($topicId);
        $platformCount = ContentTrendEntry::query()
            ->where('content_trend_topic_id', $topicId)
            ->distinct()
            ->count('platform');
        $durationHours = max(0, $topic->first_seen_at->diffInMinutes($topic->last_seen_at) / 60);
        $rankPoints = max(0, 21 - (int) ($topic->best_rank ?? 21)) * 2;
        $score = min(100, ($platformCount * 20) + $rankPoints + min(24, $durationHours) + min(16, (int) $topic->appearance_count));

        $topic->forceFill([
            'platform_count' => max(1, $platformCount),
            'cross_platform_score' => round($score, 2),
        ])->save();
    }

    private function normalizeTitle(string $title): string
    {
        $title = mb_strtolower($title);
        $title = preg_replace('/[#＃\s\p{P}\p{S}]+/u', '', $title) ?: $title;

        return mb_substr($title, 0, 240);
    }

    private function matchKeywords(string $text): array
    {
        $groups = [];
        $keywords = [];
        foreach ((array) config('content_trends.keyword_groups', []) as $group => $candidates) {
            foreach ((array) $candidates as $keyword) {
                if ($keyword !== '' && mb_stripos($text, (string) $keyword) !== false) {
                    $groups[] = (string) $group;
                    $keywords[] = (string) $keyword;
                }
            }
        }

        return [array_values(array_unique($groups)), array_values(array_unique($keywords))];
    }

    private function mergeValues(mixed $existing, array $new): array
    {
        return array_values(array_unique(array_merge(is_array($existing) ? $existing : [], $new)));
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                $timestamp = (int) $value;
                if ($timestamp > 9999999999) {
                    $timestamp = (int) floor($timestamp / 1000);
                }

                return Carbon::createFromTimestamp($timestamp);
            }

            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function numericHeat(mixed $value): ?float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $normalized = str_replace([',', ' '], '', $value);
        if (preg_match('/([\d.]+)\s*万/u', $normalized, $matches)) {
            return (float) $matches[1] * 10000;
        }
        if (preg_match('/([\d.]+)\s*亿/u', $normalized, $matches)) {
            return (float) $matches[1] * 100000000;
        }

        return is_numeric($normalized) ? (float) $normalized : null;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
