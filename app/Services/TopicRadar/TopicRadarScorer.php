<?php

namespace App\Services\TopicRadar;

use App\Models\TopicRadarDiscovery;
use App\Models\TopicRadarRule;

class TopicRadarScorer
{
    private const WEIGHTS = [
        'relevance' => 25,
        'freshness_growth' => 15,
        'interaction' => 15,
        'relative' => 15,
        'cross_platform' => 10,
        'keyword_hits' => 10,
        'data_quality' => 10,
    ];

    /**
     * @return array{total: float, tier: string, components: array<string, float|null>, reason: string, component_reasons: array<string, string>}
     */
    public function score(TopicRadarDiscovery $discovery, TopicRadarRule $rule): array
    {
        $hits = $this->keywordHits($discovery, $rule);
        $components = [
            'relevance' => $this->relevance($hits, $rule),
            'freshness_growth' => $this->freshnessGrowth($discovery),
            'interaction' => $this->interaction($discovery, $rule),
            'relative' => $this->relative($discovery),
            'cross_platform' => $this->crossPlatform($discovery),
            'keyword_hits' => $this->keywordHitScore($hits, $rule),
            'data_quality' => $this->dataQuality($discovery),
        ];
        $availableWeight = collect($components)
            ->filter(fn (?float $score) => $score !== null)
            ->keys()
            ->sum(fn (string $key) => self::WEIGHTS[$key]);
        $total = $availableWeight > 0
            ? round(min(100, array_sum(array_filter($components, is_numeric(...))) / $availableWeight * 100), 2)
            : 0.0;
        $componentReasons = $this->componentReasons($components, $discovery, $rule, $hits);

        return [
            'total' => $total,
            'tier' => $this->tier($total),
            'components' => $components,
            'reason' => implode('; ', $componentReasons),
            'component_reasons' => $componentReasons,
        ];
    }

    /**
     * @param  array<int, string>  $hits
     */
    private function relevance(array $hits, TopicRadarRule $rule): ?float
    {
        $keywords = $this->normalizedKeywords($rule->keywords ?: []);

        return $keywords === [] ? null : round(25 * count($hits) / count($keywords), 2);
    }

    private function freshnessGrowth(TopicRadarDiscovery $discovery): ?float
    {
        $freshness = null;
        if ($discovery->published_at !== null) {
            $ageHours = max(0, $discovery->published_at->floatDiffInHours(now()));
            $freshness = match (true) {
                $ageHours <= 24 => 7.5,
                $ageHours <= 72 => 6.0,
                $ageHours <= 168 => 4.5,
                $ageHours <= 720 => 2.5,
                default => 0.0,
            };
        }

        $growthRate = $this->numericEvidence($discovery, ['growth_rate', 'interactions_per_hour']);
        $growth = $growthRate === null ? null : match (true) {
            $growthRate >= 100 => 7.5,
            $growthRate >= 20 => 6.0,
            $growthRate >= 5 => 4.5,
            $growthRate > 0 => round(min(3, $growthRate * 0.6), 2),
            default => 0.0,
        };

        if ($freshness === null && $growth === null) {
            return null;
        }

        $availableWeight = ($freshness === null ? 0 : 7.5) + ($growth === null ? 0 : 7.5);

        return round(min(15, (($freshness ?? 0) + ($growth ?? 0)) / $availableWeight * 15), 2);
    }

    private function interaction(TopicRadarDiscovery $discovery, TopicRadarRule $rule): ?float
    {
        $evidence = $this->interactionEvidence($discovery, $rule);
        if ($evidence === null) {
            return null;
        }
        $engagement = $evidence['weighted_interactions'];
        $minimum = $evidence['threshold'];

        if ($minimum > 0) {
            $ratio = $engagement / $minimum;

            return round(match (true) {
                $ratio >= 10 => 15.0,
                $ratio >= 5 => 12.0,
                $ratio >= 2 => 9.0,
                $ratio >= 1 => 6.0,
                default => min(6, max(0, 6 * $ratio)),
            }, 2);
        }

        return round(min(15, max(0, log10(max(1, $engagement)) * 4)), 2);
    }

    private function relative(TopicRadarDiscovery $discovery): ?float
    {
        $ratio = $this->numericEvidence($discovery, ['relative_ratio', 'account_relative_ratio']);
        if ($ratio === null) {
            return null;
        }

        return round(match (true) {
            $ratio >= 8 => 15.0,
            $ratio >= 4 => 12.0,
            $ratio >= 2 => 9.0,
            $ratio >= 1 => 4.0,
            default => min(4, max(0, $ratio * 4)),
        }, 2);
    }

    private function crossPlatform(TopicRadarDiscovery $discovery): ?float
    {
        $platformCount = $this->numericEvidence($discovery, ['platform_count', 'source_count']);
        if ($platformCount === null) {
            return null;
        }

        return match (true) {
            $platformCount >= 3 => 10.0,
            $platformCount >= 2 => 7.5,
            default => 0.0,
        };
    }

    /**
     * @param  array<int, string>  $hits
     */
    private function keywordHitScore(array $hits, TopicRadarRule $rule): ?float
    {
        if ($this->normalizedKeywords($rule->keywords ?: []) === []) {
            return null;
        }

        return match (true) {
            count($hits) >= 2 => 10.0,
            count($hits) === 1 => 6.0,
            default => 0.0,
        };
    }

    private function dataQuality(TopicRadarDiscovery $discovery): float
    {
        return (float) min(10, count($this->dataQualityFields($discovery)) * 2);
    }

    /**
     * @return array<int, string>
     */
    private function keywordHits(TopicRadarDiscovery $discovery, TopicRadarRule $rule): array
    {
        $text = mb_strtolower(implode(' ', array_filter([
            $discovery->title,
            $discovery->summary,
            $discovery->content,
            implode(' ', (array) data_get($discovery->raw_snapshot, 'hashtags', [])),
        ])));
        $recordedHits = $this->normalizedKeywords((array) data_get($discovery->raw_snapshot, 'keyword_hits', []));

        return collect($this->normalizedKeywords($rule->keywords ?: []))
            ->filter(fn (string $keyword) => mb_stripos($text, $keyword) !== false || in_array($keyword, $recordedHits, true))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, mixed>  $keywords
     * @return array<int, string>
     */
    private function normalizedKeywords(array $keywords): array
    {
        return collect($keywords)
            ->filter(fn (mixed $keyword) => is_string($keyword) && trim($keyword) !== '')
            ->map(fn (string $keyword) => mb_strtolower(trim($keyword)))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $keys
     */
    private function numericEvidence(TopicRadarDiscovery $discovery, array $keys): ?float
    {
        foreach ($keys as $key) {
            foreach ([$discovery->metrics ?: [], $discovery->raw_snapshot ?: []] as $evidence) {
                $value = data_get($evidence, $key);
                if (is_numeric($value)) {
                    return (float) $value;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $keys
     */
    private function metric(array $metrics, array $keys): float
    {
        foreach ($keys as $key) {
            if (isset($metrics[$key]) && is_numeric($metrics[$key])) {
                return (float) $metrics[$key];
            }
        }

        return 0;
    }

    private function tier(float $total): string
    {
        return match (true) {
            $total >= 85 => 'T3',
            $total >= 70 => 'T2',
            $total >= 55 => 'T1',
            default => 'T0',
        };
    }

    /**
     * @param  array<string, float|null>  $components
     */
    private function componentReasons(
        array $components,
        TopicRadarDiscovery $discovery,
        TopicRadarRule $rule,
        array $hits,
    ): array {
        $labels = [
            'relevance' => 'Relevance',
            'freshness_growth' => 'Freshness and growth',
            'interaction' => 'Interaction',
            'relative' => 'Relative performance',
            'cross_platform' => 'Cross-platform',
            'keyword_hits' => 'Keyword hits',
            'data_quality' => 'Data quality',
        ];

        return collect($components)->mapWithKeys(function (?float $score, string $key) use ($labels, $discovery, $rule, $hits): array {
            if ($score === null) {
                return [$key => $labels[$key].' unavailable'];
            }

            $evidence = $this->reasonEvidence($key, $discovery, $rule, $hits);

            return [$key => $labels[$key].' '.$this->format($score).'/'.self::WEIGHTS[$key]
                .($evidence === '' ? '' : ' ('.$evidence.')')];
        })->all();
    }

    /**
     * @param  array<int, string>  $hits
     */
    private function reasonEvidence(
        string $key,
        TopicRadarDiscovery $discovery,
        TopicRadarRule $rule,
        array $hits,
    ): string {
        if ($key === 'relevance') {
            return 'matched: '.($hits === [] ? 'none' : implode(', ', $hits));
        }
        if ($key === 'freshness_growth') {
            $parts = [];
            if ($discovery->published_at !== null) {
                $parts[] = 'published_age_hours='.$this->format(max(0, $discovery->published_at->floatDiffInHours(now())));
            }
            $growth = $this->numericEvidence($discovery, ['growth_rate', 'interactions_per_hour']);
            if ($growth !== null) {
                $parts[] = 'growth_rate='.$this->format($growth);
            }

            return implode('; ', $parts);
        }
        if ($key === 'interaction') {
            $evidence = $this->interactionEvidence($discovery, $rule);
            if ($evidence === null) {
                return '';
            }
            $parts = ['weighted_interactions='.$this->format($evidence['weighted_interactions'])];
            if ($evidence['threshold'] > 0) {
                $parts[] = 'threshold='.$this->format($evidence['threshold']);
                $parts[] = 'ratio='.$this->format($evidence['weighted_interactions'] / $evidence['threshold']);
            }

            return implode('; ', $parts);
        }
        if ($key === 'relative') {
            return 'relative_ratio='.$this->format((float) $this->numericEvidence($discovery, ['relative_ratio', 'account_relative_ratio']));
        }
        if ($key === 'cross_platform') {
            return 'platform_count='.$this->format((float) $this->numericEvidence($discovery, ['platform_count', 'source_count']));
        }
        if ($key === 'keyword_hits') {
            return 'count='.count($hits).'; hits: '.($hits === [] ? 'none' : implode(', ', $hits));
        }
        if ($key === 'data_quality') {
            return 'present: '.implode(', ', $this->dataQualityFields($discovery));
        }

        return '';
    }

    /**
     * @return array{weighted_interactions: float, threshold: float}|null
     */
    private function interactionEvidence(TopicRadarDiscovery $discovery, TopicRadarRule $rule): ?array
    {
        $metrics = $discovery->metrics ?: [];
        $interactionKeys = [
            'likes', 'like_count', 'liked_count', 'digg_count',
            'collects', 'collect_count', 'collected_count', 'favorite_count',
            'comments', 'comment_count', 'shares', 'share_count',
            'reads', 'read_count', 'plays', 'play_count',
        ];
        if (! collect($interactionKeys)->contains(fn (string $key) => isset($metrics[$key]) && is_numeric($metrics[$key]))) {
            return null;
        }

        $likes = $this->metric($metrics, ['likes', 'like_count', 'liked_count', 'digg_count']);
        $collects = $this->metric($metrics, ['collects', 'collect_count', 'collected_count', 'favorite_count']);
        $comments = $this->metric($metrics, ['comments', 'comment_count']);
        $shares = $this->metric($metrics, ['shares', 'share_count']);
        $reads = $this->metric($metrics, ['reads', 'read_count', 'plays', 'play_count']);

        return [
            'weighted_interactions' => $discovery->source_platform === 'douyin'
                ? $likes + 2 * $collects + 3 * $comments + 4 * $shares + 0.01 * $reads
                : $likes + 2 * $collects + 2 * $comments + 3 * $shares + 0.01 * $reads,
            'threshold' => max(0, (float) $rule->minimum_interactions),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function dataQualityFields(TopicRadarDiscovery $discovery): array
    {
        return collect([
            'title' => filled($discovery->title),
            'summary_or_content' => filled($discovery->summary) || filled($discovery->content),
            'source_url' => filled($discovery->source_url),
            'author' => filled($discovery->author_name) || filled($discovery->author_external_id),
            'published_metrics' => $discovery->published_at !== null && ($discovery->metrics ?: []) !== [],
        ])->filter()->keys()->all();
    }

    private function format(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
