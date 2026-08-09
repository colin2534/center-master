<?php

namespace App\Services\TopicRadar;

use App\Models\TopicRadarKeyword;
use App\Models\TopicRadarRule;
use App\Models\TopicRadarTopic;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TopicRadarKeywordService
{
    /**
     * @param  iterable<int, mixed>  $suggestions
     * @param  array<string, mixed>  $sourceMetadata
     * @return Collection<int, TopicRadarKeyword>
     */
    public function recordSuggestions(
        TopicRadarRule $rule,
        iterable $suggestions,
        string $source = 'platform_suggestion',
        array $sourceMetadata = [],
    ): Collection {
        return DB::transaction(function () use ($rule, $suggestions, $source, $sourceMetadata): Collection {
            $seeds = $this->ensureSeeds($rule);
            $excluded = $this->normalizeMany($rule->excluded_keywords ?: []);
            $suggestions = $this->normalizeMany(is_array($suggestions) ? $suggestions : iterator_to_array($suggestions));

            return collect($suggestions)
                ->reject(fn (string $keyword) => in_array($keyword, $seeds, true) || in_array($keyword, $excluded, true))
                ->map(function (string $keyword) use ($rule, $source, $sourceMetadata): TopicRadarKeyword {
                    $identity = [
                        'user_id' => $rule->user_id,
                        'topic_radar_rule_id' => $rule->id,
                        'keyword' => $keyword,
                    ];
                    $now = now();
                    try {
                        TopicRadarKeyword::query()->upsert([[
                            ...$identity,
                            'source' => $source,
                            'source_metadata' => json_encode(['failure_count' => 0], JSON_UNESCAPED_UNICODE),
                            'status' => 'pending',
                            'weight' => 1,
                            'hit_count' => 0,
                            'first_hit_at' => $now,
                            'last_hit_at' => $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]], ['user_id', 'topic_radar_rule_id', 'keyword'], ['last_hit_at', 'updated_at']);
                    } catch (QueryException $exception) {
                        if (! $this->isUniqueViolation($exception)) {
                            throw $exception;
                        }
                    }

                    $record = TopicRadarKeyword::query()
                        ->where($identity)
                        ->lockForUpdate()
                        ->firstOrFail();
                    $metadata = array_replace($record->source_metadata ?: [], $sourceMetadata);
                    $metadata['failure_count'] = (int) ($metadata['failure_count'] ?? 0);
                    $metadata['suggestion_sources'] = collect($metadata['suggestion_sources'] ?? [])
                        ->push($source)
                        ->unique()
                        ->values()
                        ->all();
                    $record->fill([
                        'source_metadata' => $metadata,
                        'hit_count' => (int) $record->hit_count + 1,
                        'first_hit_at' => $record->first_hit_at ?: $now,
                        'last_hit_at' => $now,
                    ])->save();

                    return $record;
                })
                ->values();
        });
    }

    public function applyFeedback(TopicRadarTopic $topic, string $status): void
    {
        if (! in_array($status, ['adopted', 'worth_following', 'irrelevant'], true)) {
            return;
        }

        DB::transaction(function () use ($topic, $status): void {
            $lockedTopic = TopicRadarTopic::query()->whereKey($topic->id)->lockForUpdate()->first();
            if ($lockedTopic === null) {
                return;
            }
            $scores = $lockedTopic->scores ?: [];
            if (data_get($scores, 'feedback.last_applied_status') === $status) {
                return;
            }

            $rule = $lockedTopic->rule()->first();
            if ($rule === null) {
                return;
            }

            $seeds = $this->ensureSeeds($rule);
            $matched = $this->normalizeMany($lockedTopic->keywords ?: []);
            TopicRadarKeyword::query()
                ->where('user_id', $lockedTopic->user_id)
                ->where('topic_radar_rule_id', $rule->id)
                ->whereIn('keyword', $matched)
                ->lockForUpdate()
                ->get()
                ->reject(fn (TopicRadarKeyword $keyword) => $keyword->source === 'seed' || in_array($keyword->keyword, $seeds, true))
                ->each(function (TopicRadarKeyword $keyword) use ($status): void {
                    $metadata = $keyword->source_metadata ?: [];
                    $weight = (float) $keyword->weight;

                    if ($status === 'adopted') {
                        $weight += 0.5;
                        $metadata['adopted_count'] = (int) ($metadata['adopted_count'] ?? 0) + 1;
                        $metadata['high_score_hit_count'] = (int) ($metadata['high_score_hit_count'] ?? 0) + 1;
                    } elseif ($status === 'worth_following') {
                        $weight += 0.25;
                        $metadata['worth_following_count'] = (int) ($metadata['worth_following_count'] ?? 0) + 1;
                        $metadata['high_score_hit_count'] = (int) ($metadata['high_score_hit_count'] ?? 0) + 1;
                    } else {
                        $weight = max(0.1, $weight - 0.25);
                        $metadata['failure_count'] = (int) ($metadata['failure_count'] ?? 0) + 1;
                    }

                    $keyword->forceFill([
                        'weight' => round($weight, 2),
                        'source_metadata' => $metadata,
                    ])->save();
                });

            data_set($scores, 'feedback', [
                'last_applied_status' => $status,
                'applied_at' => now()->toDateTimeString(),
            ]);
            $lockedTopic->forceFill([
                'status' => $status,
                'reviewed_at' => now(),
                'scores' => $scores,
            ])->save();
            $topic->setRawAttributes($lockedTopic->getAttributes(), true)->syncOriginal();
        });
    }

    /**
     * @return array<int, string>
     */
    private function ensureSeeds(TopicRadarRule $rule): array
    {
        $seeds = $this->normalizeMany($rule->keywords ?: []);
        $now = now();

        foreach ($seeds as $seed) {
            TopicRadarKeyword::query()->upsert([[
                'user_id' => $rule->user_id,
                'topic_radar_rule_id' => $rule->id,
                'keyword' => $seed,
                'source' => 'seed',
                'status' => 'active',
                'weight' => 1,
                'hit_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]], ['user_id', 'topic_radar_rule_id', 'keyword'], ['source', 'status', 'updated_at']);
        }

        return $seeds;
    }

    /**
     * @param  array<int, mixed>  $keywords
     * @return array<int, string>
     */
    private function normalizeMany(array $keywords): array
    {
        return collect($keywords)
            ->filter(fn (mixed $keyword) => is_string($keyword) && trim($keyword) !== '')
            ->map(fn (string $keyword) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $keyword))))
            ->unique()
            ->values()
            ->all();
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return in_array((string) ($exception->errorInfo[0] ?? $exception->getCode()), ['23000', '23505'], true);
    }
}
