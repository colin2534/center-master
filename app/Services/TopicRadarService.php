<?php

namespace App\Services;

use App\Models\ContentMaterial;
use App\Models\ContentTrendTopic;
use App\Models\TopicRadarCandidate;
use App\Models\TopicRadarRule;
use App\Models\TopicRadarRun;
use App\Services\TopicRadar\StoredTopicRadarDiscoveryProvider;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class TopicRadarService
{
    public function __construct(private readonly StoredTopicRadarDiscoveryProvider $storedDiscoveryProvider) {}

    public function storedDiscoveries(TopicRadarRule $rule): array
    {
        return $this->storedDiscoveryProvider->discover($rule);
    }

    public function scan(TopicRadarRule $rule, string $trigger = 'manual'): array
    {
        $run = TopicRadarRun::query()->create([
            'user_id' => $rule->user_id,
            'topic_radar_rule_id' => $rule->id,
            'trigger' => $trigger,
            'status' => 'running',
            'scoring_version' => 'v1',
            'config_snapshot' => $rule->only([
                'id', 'name', 'keywords', 'excluded_keywords', 'platforms', 'recommended_formats',
                'minimum_interactions', 'lookback_days', 'version',
            ]),
            'started_at' => now(),
        ]);

        try {
            $diagnostics = [];
            $materials = $this->matchingMaterials($rule, $diagnostics);
            $trends = $this->matchingTrends($rule, $diagnostics);
            $candidates = collect();

            foreach ($materials as $material) {
                $candidates->push($this->storeMaterialCandidate($rule, $material));
            }
            foreach ($trends as $trend) {
                $candidates->push($this->storeTrendCandidate($rule, $trend));
            }

            $rule->forceFill(['last_run_at' => now()])->save();
            $run->forceFill([
                'status' => 'completed',
                'scanned_count' => $materials->count() + $trends->count(),
                'selected_count' => $candidates->count(),
                'finished_at' => now(),
            ])->save();

            return [
                'run_id' => $run->id,
                'scanned' => $run->scanned_count,
                'selected' => $run->selected_count,
                'diagnostics' => $diagnostics,
                'candidates' => $candidates->map(fn (TopicRadarCandidate $candidate) => $this->candidateArray($candidate))->all(),
            ];
        } catch (Throwable $exception) {
            $run->forceFill([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
                'finished_at' => now(),
            ])->save();
            throw $exception;
        }
    }

    public function dashboard(int $userId, ?string $status = null): array
    {
        $query = TopicRadarCandidate::query()
            ->where('user_id', $userId)
            ->with('rule:id,name')
            ->latest('total_score')
            ->latest('last_seen_at');

        if ($status) {
            $query->where('status', $status);
        }

        $candidates = $query->limit(100)->get();
        $today = now()->startOfDay();

        return [
            'rules' => TopicRadarRule::query()
                ->where('user_id', $userId)
                ->withCount('candidates')
                ->latest('id')
                ->get(),
            'candidates' => $candidates->map(fn (TopicRadarCandidate $candidate) => $this->candidateArray($candidate))->all(),
            'stats' => [
                'today_candidates' => TopicRadarCandidate::query()->where('user_id', $userId)->where('last_seen_at', '>=', $today)->count(),
                'priority_candidates' => TopicRadarCandidate::query()->where('user_id', $userId)->whereIn('tier', ['T2', 'T3'])->whereNotIn('status', ['irrelevant'])->count(),
                'abnormal_posts' => TopicRadarCandidate::query()->where('user_id', $userId)->where('relative_ratio', '>=', 2)->count(),
                'adopted_candidates' => TopicRadarCandidate::query()->where('user_id', $userId)->where('status', 'adopted')->count(),
            ],
            'latest_run' => TopicRadarRun::query()->where('user_id', $userId)->latest('id')->first(),
            'data_stats' => [
                'materials' => ContentMaterial::query()->where('user_id', $userId)->count(),
                'sources' => \App\Models\ContentSource::query()->where('user_id', $userId)->where('enabled', true)->count(),
                'trend_topics' => ContentTrendTopic::query()->count(),
            ],
        ];
    }

    public function candidateArray(TopicRadarCandidate $candidate): array
    {
        return [
            'id' => $candidate->id,
            'rule_id' => $candidate->topic_radar_rule_id,
            'rule_name' => $candidate->rule?->name,
            'content_material_id' => $candidate->content_material_id,
            'content_trend_topic_id' => $candidate->content_trend_topic_id,
            'source_type' => $candidate->source_type,
            'source_platform' => $candidate->source_platform,
            'title' => $candidate->title,
            'summary' => $candidate->summary,
            'source_url' => $candidate->source_url,
            'author_name' => $candidate->author_name,
            'total_score' => (float) $candidate->total_score,
            'relative_ratio' => $candidate->relative_ratio === null ? null : (float) $candidate->relative_ratio,
            'growth_rate' => $candidate->growth_rate === null ? null : (float) $candidate->growth_rate,
            'tier' => $candidate->tier,
            'scoring_version' => $candidate->scoring_version,
            'scores' => $candidate->scores ?: [],
            'evidence' => $candidate->evidence ?: [],
            'recommendation_reason' => $candidate->recommendation_reason,
            'adaptation_direction' => $candidate->adaptation_direction,
            'recommended_formats' => $candidate->recommended_formats ?: [],
            'status' => $candidate->status,
            'feedback_note' => $candidate->feedback_note,
            'first_seen_at' => $candidate->first_seen_at?->toDateTimeString(),
            'last_seen_at' => $candidate->last_seen_at?->toDateTimeString(),
        ];
    }

    private function matchingMaterials(TopicRadarRule $rule, array &$diagnostics): Collection
    {
        $platforms = array_values(array_filter($rule->platforms ?: []));
        $materials = ContentMaterial::query()
            ->where('user_id', $rule->user_id)
            ->when($platforms !== [], fn ($query) => $query->whereIn('source_platform', $platforms))
            ->where(function ($query) use ($rule) {
                foreach ($rule->keywords as $keyword) {
                    $query->orWhere('title', 'like', '%'.$keyword.'%')
                        ->orWhere('original_text', 'like', '%'.$keyword.'%')
                        ->orWhere('transcript', 'like', '%'.$keyword.'%');
                }
            })
            ->with(['metricSnapshots' => fn ($query) => $query->latest('captured_at')->limit(2)])
            ->latest('published_at')
            ->limit(300)
            ->get();

        $diagnostics['materials_keyword_matched'] = $materials->count();
        $cutoff = now()->subDays($rule->lookback_days);
        $recentMaterials = $materials->filter(function (ContentMaterial $material) use ($cutoff) {
            $latestRelevantTime = collect([$material->published_at, $material->first_collected_at, $material->created_at])
                ->filter()
                ->sortDesc()
                ->first();
            return $latestRelevantTime === null || $latestRelevantTime->gte($cutoff);
        });
        $diagnostics['materials_outside_window'] = $materials->count() - $recentMaterials->count();

        $selected = $recentMaterials->filter(function (ContentMaterial $material) use ($rule) {
            $text = $this->searchableText($material);
            if (collect($rule->excluded_keywords ?: [])->contains(fn ($word) => $word !== '' && mb_stripos($text, $word) !== false)) {
                return false;
            }

            return $this->engagementScore($material->source_platform, $material->metrics ?: []) >= $rule->minimum_interactions;
        })->values();
        $diagnostics['materials_selected'] = $selected->count();

        return $selected;
    }

    private function matchingTrends(TopicRadarRule $rule, array &$diagnostics): Collection
    {
        $trends = ContentTrendTopic::query()
            ->where('last_seen_at', '>=', now()->subDays($rule->lookback_days))
            ->where(function ($query) use ($rule) {
                foreach ($rule->keywords as $keyword) {
                    $query->orWhere('title', 'like', '%'.$keyword.'%');
                }
            })
            ->with(['entries' => fn ($query) => $query->latest('captured_at')->limit(1)])
            ->limit(100)
            ->get()
            ->filter(function (ContentTrendTopic $topic) use ($rule) {
                $text = $topic->title;
                return ! collect($rule->excluded_keywords ?: [])->contains(
                    fn ($word) => $word !== '' && mb_stripos($text, $word) !== false
                );
            })
            ->values();
        $diagnostics['trends_selected'] = $trends->count();

        return $trends;
    }

    private function storeMaterialCandidate(TopicRadarRule $rule, ContentMaterial $material): TopicRadarCandidate
    {
        $engagement = $this->engagementScore($material->source_platform, $material->metrics ?: []);
        $relativeRatio = $this->relativeRatio($material, $engagement);
        $growthRate = $this->growthRate($material);
        $keywordHits = $this->keywordHits($this->searchableText($material), $rule->keywords);

        $scores = [
            'relative' => $relativeRatio === null ? 0 : ($relativeRatio >= 8 ? 30 : ($relativeRatio >= 4 ? 25 : ($relativeRatio >= 2 ? 18 : min(12, $relativeRatio * 8)))),
            'growth' => $growthRate === null ? 0 : min(15, max(0, log10(max(1, $growthRate)) * 4)),
            'interaction' => min(20, max(0, log10(max(1, $engagement)) * 5)),
            'keyword_fit' => min(25, count($keywordHits) * 15),
            'data_quality' => filled($material->title) && ! empty($material->metrics) ? 10 : 5,
        ];
        $total = round(min(100, array_sum($scores)), 2);
        $tier = $this->tier($total, $relativeRatio);
        $reason = $this->materialReason($keywordHits, $engagement, $relativeRatio, $growthRate);

        return DB::transaction(function () use ($rule, $material, $engagement, $relativeRatio, $growthRate, $keywordHits, $scores, $total, $tier, $reason) {
            $candidate = TopicRadarCandidate::query()->firstOrNew([
                'user_id' => $rule->user_id,
                'topic_radar_rule_id' => $rule->id,
                'candidate_key' => 'material:'.$material->id,
            ]);
            $candidate->fill([
                'content_material_id' => $material->id,
                'source_type' => 'material',
                'source_platform' => $material->source_platform,
                'title' => $material->title ?: mb_substr((string) ($material->original_text ?: $material->transcript), 0, 160),
                'summary' => mb_substr((string) ($material->original_text ?: $material->transcript), 0, 500),
                'source_url' => $material->source_url,
                'author_name' => $material->author_name,
                'total_score' => $total,
                'relative_ratio' => $relativeRatio,
                'growth_rate' => $growthRate,
                'tier' => $tier,
                'scoring_version' => 'v1',
                'scores' => $scores,
                'evidence' => [
                    'keyword_hits' => $keywordHits,
                    'engagement_score' => round($engagement, 2),
                    'metrics' => $material->metrics ?: [],
                    'published_at' => $material->published_at?->toDateTimeString(),
                ],
                'recommendation_reason' => $reason,
                'adaptation_direction' => '围绕“'.$rule->name.'”保留选题机制，结合自己的账号定位重新表达。',
                'recommended_formats' => $rule->recommended_formats ?: ['短视频口播', '小红书图文'],
                'first_seen_at' => $candidate->exists ? $candidate->first_seen_at : now(),
                'last_seen_at' => now(),
            ]);
            $candidate->save();

            return $candidate->load('rule:id,name');
        });
    }

    private function storeTrendCandidate(TopicRadarRule $rule, ContentTrendTopic $topic): TopicRadarCandidate
    {
        $entry = $topic->entries->first();
        $keywordHits = $this->keywordHits($topic->title, $rule->keywords);
        $durationMinutes = max(0, $topic->first_seen_at->diffInMinutes($topic->last_seen_at));
        $scores = [
            'rank' => $topic->best_rank ? max(0, 25 - $topic->best_rank) : 0,
            'rising' => max(0, min(20, (int) ($entry?->rank_delta ?? 0) * 3)),
            'duration' => min(15, $durationMinutes / 60),
            'cross_platform' => min(15, max((int) $topic->platform_count * 5, (float) $topic->cross_platform_score)),
            'keyword_fit' => min(25, count($keywordHits) * 15),
        ];
        $total = round(min(100, array_sum($scores)), 2);

        $candidate = TopicRadarCandidate::query()->firstOrNew([
            'user_id' => $rule->user_id,
            'topic_radar_rule_id' => $rule->id,
            'candidate_key' => 'trend:'.$topic->id,
        ]);
        $candidate->fill([
            'content_trend_topic_id' => $topic->id,
            'source_type' => 'trend',
            'source_platform' => $entry?->platform,
            'title' => $topic->title,
            'summary' => $entry?->summary,
            'source_url' => $entry?->url,
            'total_score' => $total,
            'tier' => $this->tier($total, null),
            'scoring_version' => 'v1',
            'scores' => $scores,
            'evidence' => [
                'keyword_hits' => $keywordHits,
                'best_rank' => $topic->best_rank,
                'rank_delta' => $entry?->rank_delta,
                'duration_minutes' => $durationMinutes,
                'platform_count' => $topic->platform_count,
                'cross_platform_score' => (float) $topic->cross_platform_score,
            ],
            'recommendation_reason' => "命中监控主题，持续上榜 {$durationMinutes} 分钟，覆盖 {$topic->platform_count} 个平台。",
            'adaptation_direction' => '从热点与“'.$rule->name.'”的交集切入，先核验事实与时效，再转成适合账号的内容。',
            'recommended_formats' => $rule->recommended_formats ?: ['热点口播', '小红书图文'],
            'first_seen_at' => $candidate->exists ? $candidate->first_seen_at : now(),
            'last_seen_at' => now(),
        ]);
        $candidate->save();

        return $candidate->load('rule:id,name');
    }

    private function relativeRatio(ContentMaterial $material, float $engagement): ?float
    {
        if (! $material->content_source_id) {
            return null;
        }

        $scores = ContentMaterial::query()
            ->where('user_id', $material->user_id)
            ->where('content_source_id', $material->content_source_id)
            ->whereKeyNot($material->id)
            ->whereNotNull('metrics')
            ->get(['source_platform', 'metrics'])
            ->map(fn (ContentMaterial $item) => $this->engagementScore($item->source_platform, $item->metrics ?: []))
            ->filter(fn ($score) => $score > 0)
            ->sort()
            ->values();

        if ($scores->count() < 5) {
            return null;
        }

        $middle = intdiv($scores->count(), 2);
        $median = $scores->count() % 2
            ? $scores[$middle]
            : ($scores[$middle - 1] + $scores[$middle]) / 2;

        return $median > 0 ? round($engagement / $median, 2) : null;
    }

    private function growthRate(ContentMaterial $material): ?float
    {
        $snapshots = $material->metricSnapshots->sortByDesc('captured_at')->values();
        if ($snapshots->count() < 2) {
            return null;
        }

        $latest = $snapshots[0];
        $previous = $snapshots[1];
        $hours = max(0.0167, $previous->captured_at->floatDiffInHours($latest->captured_at));
        $delta = $this->engagementScore($material->source_platform, $latest->metrics ?: [])
            - $this->engagementScore($material->source_platform, $previous->metrics ?: []);

        return round(max(0, $delta / $hours), 2);
    }

    private function engagementScore(string $platform, array $metrics): float
    {
        $likes = $this->metric($metrics, ['likes', 'like_count', 'liked_count', 'digg_count']);
        $collects = $this->metric($metrics, ['collects', 'collect_count', 'collected_count', 'favorite_count']);
        $comments = $this->metric($metrics, ['comments', 'comment_count']);
        $shares = $this->metric($metrics, ['shares', 'share_count']);

        return $platform === 'douyin'
            ? $likes + 2 * $collects + 3 * $comments + 4 * $shares
            : $likes + 2 * $collects + 2 * $comments + 3 * $shares;
    }

    private function metric(array $metrics, array $keys): float
    {
        foreach ($keys as $key) {
            if (isset($metrics[$key]) && is_numeric($metrics[$key])) {
                return (float) $metrics[$key];
            }
        }
        return 0;
    }

    private function searchableText(ContentMaterial $material): string
    {
        return implode(' ', array_filter([
            $material->title,
            $material->original_text,
            $material->transcript,
            implode(' ', $material->hashtags ?: []),
            implode(' ', $material->tags ?: []),
        ]));
    }

    private function keywordHits(string $text, array $keywords): array
    {
        return collect($keywords)
            ->filter(fn ($keyword) => $keyword !== '' && mb_stripos($text, $keyword) !== false)
            ->values()
            ->all();
    }

    private function tier(float $score, ?float $relativeRatio): string
    {
        if ($score >= 85 || ($relativeRatio !== null && $relativeRatio >= 8)) return 'T3';
        if ($score >= 70 || ($relativeRatio !== null && $relativeRatio >= 4)) return 'T2';
        if ($score >= 55 || ($relativeRatio !== null && $relativeRatio >= 2)) return 'T1';
        return 'T0';
    }

    private function materialReason(array $hits, float $engagement, ?float $ratio, ?float $growth): string
    {
        $parts = ['命中 '.implode('、', $hits), '加权互动 '.number_format($engagement, 0)];
        if ($ratio !== null) $parts[] = '达到账号常态的 '.$ratio.' 倍';
        if ($growth !== null) $parts[] = '每小时新增互动约 '.number_format($growth, 0);
        return implode('；', $parts).'。';
    }
}
