<?php

namespace App\Services\TopicRadar;

use App\Models\AiApiIntegration;
use App\Models\TopicRadarDiscovery;
use App\Models\TopicRadarRule;
use App\Models\TopicRadarTopic;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class TopicRadarClusterer
{
    private int $remainingAnalysisGroups = 0;

    public function __construct(private readonly TopicRadarScorer $scorer) {}

    /**
     * @param  Collection<int, TopicRadarDiscovery>  $discoveries
     * @return Collection<int, TopicRadarTopic>
     */
    public function cluster(TopicRadarRule $rule, Collection $discoveries): Collection
    {
        $this->remainingAnalysisGroups = max(0, (int) config('topic_radar.analysis.max_groups_per_run', 3));

        $incoming = $discoveries
            ->filter(fn (mixed $discovery) => $discovery instanceof TopicRadarDiscovery
                && $discovery->exists
                && (int) $discovery->user_id === (int) $rule->user_id
                && (int) $discovery->topic_radar_rule_id === (int) $rule->id)
            ->sortBy(fn (TopicRadarDiscovery $discovery) => [$discovery->id, $discovery->identity_hash])
            ->values();
        if ($incoming->isEmpty()) {
            return collect();
        }

        $existingTopics = TopicRadarTopic::query()
            ->where('user_id', $rule->user_id)
            ->where('topic_radar_rule_id', $rule->id)
            ->with('discoveries')
            ->get();
        $allDiscoveries = $incoming
            ->merge($existingTopics->flatMap->discoveries)
            ->unique('id')
            ->sortBy(fn (TopicRadarDiscovery $discovery) => [$discovery->id, $discovery->identity_hash])
            ->values();
        $incomingIds = $incoming->pluck('id')->all();

        return collect($this->groups($allDiscoveries))
            ->filter(fn (Collection $group) => $group->pluck('id')->intersect($incomingIds)->isNotEmpty())
            ->map(function (Collection $group) use ($rule, $existingTopics): TopicRadarTopic {
                $groupIds = $group->pluck('id')->all();
                $matchedTopics = $existingTopics->filter(function (TopicRadarTopic $topic) use ($group, $groupIds): bool {
                    return $topic->discoveries->pluck('id')->intersect($groupIds)->isNotEmpty()
                        || $group->contains(fn (TopicRadarDiscovery $discovery) => $this->titlesOverlap($topic->title, $discovery->title));
                })->sortBy('id')->values();

                if ($matchedTopics->isNotEmpty()) {
                    $group = $group
                        ->merge($matchedTopics->flatMap->discoveries)
                        ->unique('id')
                        ->sortBy('id')
                        ->values();
                }

                return $this->storeGroup($rule, $group, $matchedTopics);
            })
            ->values();
    }

    /**
     * @param  Collection<int, TopicRadarDiscovery>  $discoveries
     * @return array<int, Collection<int, TopicRadarDiscovery>>
     */
    private function groups(Collection $discoveries): array
    {
        $discoveries = $discoveries->values();
        $parents = range(0, max(0, $discoveries->count() - 1));

        for ($left = 0; $left < $discoveries->count(); $left++) {
            for ($right = $left + 1; $right < $discoveries->count(); $right++) {
                if ($this->titlesOverlap($discoveries[$left]->title, $discoveries[$right]->title)) {
                    $this->union($parents, $left, $right);
                }
            }
        }

        $groups = [];
        foreach ($discoveries as $index => $discovery) {
            $groups[$this->root($parents, $index)][] = $discovery;
        }

        return collect($groups)
            ->map(fn (array $group) => collect($group)->sortBy('id')->values())
            ->sortBy(fn (Collection $group) => $group->min('id'))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int>  $parents
     */
    private function root(array &$parents, int $index): int
    {
        while ($parents[$index] !== $index) {
            $parents[$index] = $parents[$parents[$index]];
            $index = $parents[$index];
        }

        return $index;
    }

    /**
     * @param  array<int, int>  $parents
     */
    private function union(array &$parents, int $left, int $right): void
    {
        $leftRoot = $this->root($parents, $left);
        $rightRoot = $this->root($parents, $right);
        if ($leftRoot !== $rightRoot) {
            $parents[max($leftRoot, $rightRoot)] = min($leftRoot, $rightRoot);
        }
    }

    /**
     * @param  Collection<int, TopicRadarDiscovery>  $group
     */
    private function storeGroup(TopicRadarRule $rule, Collection $group, Collection $existingTopics): TopicRadarTopic
    {
        $scored = $group->map(fn (TopicRadarDiscovery $discovery) => [
            'discovery' => $discovery,
            'score' => $this->scorer->score($discovery, $rule),
        ]);
        $representative = $scored
            ->sortByDesc(fn (array $item) => [$item['score']['total'], -$item['discovery']->id])
            ->first();
        $aggregate = $this->aggregateScores($scored, $group);
        $shortlisted = $aggregate['total'] >= 55;
        $shouldAnalyze = $shortlisted && $this->remainingAnalysisGroups > 0;
        if ($shouldAnalyze) {
            $this->remainingAnalysisGroups--;
        }
        $analysis = $shouldAnalyze ? $this->analyze($rule, $scored) : null;
        $analysisFailed = $shortlisted && $analysis === null;
        $canonicalKey = (string) ($existingTopics->first()?->canonical_key
            ?: hash('sha256', $this->normalizeTitle((string) $group->sortBy('id')->first()->title)));

        try {
            return $this->persistGroup(
                $rule,
                $group,
                $analysis,
                $analysisFailed,
                $canonicalKey,
            );
        } catch (QueryException $exception) {
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            $topic = TopicRadarTopic::query()
                ->where('user_id', $rule->user_id)
                ->where('topic_radar_rule_id', $rule->id)
                ->where('canonical_key', $canonicalKey)
                ->first();
            if ($topic === null) {
                throw $exception;
            }

            return $this->persistGroup(
                $rule,
                $group,
                $analysis,
                $analysisFailed,
                $canonicalKey,
            );
        }
    }

    private function persistGroup(
        TopicRadarRule $rule,
        Collection $group,
        ?array $analysis,
        bool $analysisFailed,
        string $canonicalKey,
    ): TopicRadarTopic {
        return DB::transaction(function () use (
            $rule,
            $group,
            $analysis,
            $analysisFailed,
            $canonicalKey,
        ): TopicRadarTopic {
            $lockedTopics = TopicRadarTopic::query()
                ->where('user_id', $rule->user_id)
                ->where('topic_radar_rule_id', $rule->id)
                ->lockForUpdate()
                ->get();
            $lockedTopicIds = $lockedTopics->pluck('id')->all();
            $pivots = $lockedTopicIds === []
                ? collect()
                : DB::table('topic_radar_discovery_topic')
                    ->whereIn('topic_radar_topic_id', $lockedTopicIds)
                    ->lockForUpdate()
                    ->get();
            $relatedDiscoveryIds = $pivots->pluck('topic_radar_discovery_id')->unique()->all();
            $groupIds = $group->pluck('id')->all();
            $lockedDiscoveries = TopicRadarDiscovery::query()
                ->whereIn('id', array_values(array_unique([...$groupIds, ...$relatedDiscoveryIds])))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $currentGroup = collect($groupIds)
                ->map(fn (int $id) => $lockedDiscoveries->get($id))
                ->filter()
                ->values();
            $topicDiscoveryIds = $pivots
                ->groupBy('topic_radar_topic_id')
                ->map(fn (Collection $rows) => $rows->pluck('topic_radar_discovery_id')->all());
            $matchedTopics = $lockedTopics->filter(function (TopicRadarTopic $candidate) use (
                $canonicalKey,
                $currentGroup,
                $topicDiscoveryIds,
                $lockedDiscoveries,
            ): bool {
                $candidateDiscoveryIds = $topicDiscoveryIds->get($candidate->id, []);
                $candidateDiscoveries = collect($candidateDiscoveryIds)
                    ->map(fn (int $id) => $lockedDiscoveries->get($id))
                    ->filter();

                return $candidate->canonical_key === $canonicalKey
                    || $currentGroup->pluck('id')->intersect($candidateDiscoveryIds)->isNotEmpty()
                    || $currentGroup->contains(fn (TopicRadarDiscovery $discovery) => $this->titlesOverlap($candidate->title, $discovery->title))
                    || $candidateDiscoveries->contains(fn (TopicRadarDiscovery $existing) => $currentGroup->contains(
                        fn (TopicRadarDiscovery $incoming) => $this->titlesOverlap($existing->title, $incoming->title)
                    ));
            })->sortBy('id')->values();

            if ($matchedTopics->isNotEmpty()) {
                $matchedDiscoveryIds = $matchedTopics
                    ->flatMap(fn (TopicRadarTopic $candidate) => $topicDiscoveryIds->get($candidate->id, []));
                $currentGroup = $currentGroup
                    ->merge($matchedDiscoveryIds->map(fn (int $id) => $lockedDiscoveries->get($id)))
                    ->filter()
                    ->unique('id')
                    ->sortBy('id')
                    ->values();
            }

            $scored = $currentGroup->map(fn (TopicRadarDiscovery $discovery) => [
                'discovery' => $discovery,
                'score' => $this->scorer->score($discovery, $rule),
            ]);
            $representative = $scored
                ->sortByDesc(fn (array $item) => [$item['score']['total'], -$item['discovery']->id])
                ->first();
            $aggregate = $this->aggregateScores($scored, $currentGroup);
            $canonicalTitle = (string) $representative['discovery']->title;
            $topicIds = $matchedTopics->pluck('id')->all();
            $topic = $topicIds === []
                ? TopicRadarTopic::query()->firstOrNew([
                    'user_id' => $rule->user_id,
                    'topic_radar_rule_id' => $rule->id,
                    'canonical_key' => $canonicalKey,
                ])
                : $matchedTopics->first();
            $humanStatus = $matchedTopics
                ->pluck('status')
                ->first(fn (?string $status) => in_array($status, ['worth_following', 'watching', 'irrelevant', 'adopted'], true));
            $fallbackKeywords = $this->fallbackKeywords($rule, $currentGroup);
            $topicScores = $aggregate;
            $feedback = data_get($topic->scores, 'feedback') ?: $matchedTopics
                ->map(fn (TopicRadarTopic $existing) => data_get($existing->scores, 'feedback'))
                ->first(fn (mixed $value) => is_array($value));
            if ($feedback !== null) {
                $topicScores['feedback'] = $feedback;
            }
            $topic->fill([
                'title' => $analysis['title'] ?? ($topic->title ?: $canonicalTitle),
                'summary' => $analysis['summary'] ?? ($topic->summary ?: $representative['discovery']->summary),
                'audience' => $analysis['audience'] ?? ($topic->audience ?: []),
                'pain_points' => $analysis['pain_points'] ?? ($topic->pain_points ?: []),
                'keywords' => $analysis['keywords'] ?? ($topic->keywords ?: $fallbackKeywords),
                'scores' => $topicScores,
                'total_score' => $aggregate['total'],
                'status' => $humanStatus ?: ($analysisFailed ? 'analysis_pending' : 'pending'),
                'first_seen_at' => $topic->first_seen_at ?: ($currentGroup->min('first_seen_at') ?: now()),
                'last_seen_at' => $currentGroup->max('last_seen_at') ?: now(),
            ])->save();

            $platformCount = $currentGroup->pluck('source_platform')->filter()->unique()->count();
            $attachments = $scored->mapWithKeys(function (array $item, int $index) use ($platformCount): array {
                return [$item['discovery']->id => [
                    'relevance_score' => $item['score']['components']['relevance'] ?? 0,
                    'evidence_role' => $index === 0 ? 'original_hit' : ($platformCount > 1 ? 'cross_platform' : 'supporting'),
                ]];
            })->all();
            $topic->discoveries()->syncWithoutDetaching($attachments);
            if (count($topicIds) > 1) {
                TopicRadarTopic::query()->whereKey($topicIds)->whereKeyNot($topic->id)->delete();
            }

            $topic->load('discoveries');
            $topic->forceFill([
                'discovery_count' => $topic->discoveries->count(),
                'evidence_count' => $topic->discoveries->count(),
                'source_count' => $topic->discoveries->pluck('source_platform')->filter()->unique()->count(),
                'first_seen_at' => $topic->discoveries->min('first_seen_at') ?: $topic->first_seen_at,
                'last_seen_at' => $topic->discoveries->max('last_seen_at') ?: $topic->last_seen_at,
            ])->save();

            return $topic;
        });
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return in_array((string) ($exception->errorInfo[0] ?? $exception->getCode()), ['23000', '23505'], true);
    }

    /**
     * @param  Collection<int, array{discovery: TopicRadarDiscovery, score: array}>  $scored
     * @param  Collection<int, TopicRadarDiscovery>  $group
     * @return array{total: float, tier: string, components: array<string, float|null>, reason: string}
     */
    private function aggregateScores(Collection $scored, Collection $group): array
    {
        $keys = ['relevance', 'freshness_growth', 'interaction', 'relative', 'cross_platform', 'keyword_hits', 'data_quality'];
        $components = [];
        $componentEvidence = [];
        foreach ($keys as $key) {
            $winner = $scored
                ->filter(fn (array $item) => is_numeric(data_get($item, 'score.components.'.$key)))
                ->sort(function (array $left, array $right) use ($key): int {
                    $scoreComparison = data_get($right, 'score.components.'.$key) <=> data_get($left, 'score.components.'.$key);

                    return $scoreComparison !== 0 ? $scoreComparison : $left['discovery']->id <=> $right['discovery']->id;
                })
                ->first();
            $components[$key] = $winner === null ? null : round((float) data_get($winner, 'score.components.'.$key), 2);
            $componentEvidence[$key] = $winner === null ? null : [
                'source' => 'discovery',
                'discovery_id' => $winner['discovery']->id,
                'title' => $winner['discovery']->title,
                'score' => $components[$key],
                'reason' => data_get($winner, 'score.component_reasons.'.$key),
            ];
        }
        $sourceCount = $group->pluck('source_platform')->filter()->unique()->count();
        if ($sourceCount > 1) {
            $components['cross_platform'] = $sourceCount >= 3 ? 10.0 : 7.5;
            $platforms = $group->pluck('source_platform')->filter()->unique()->sort()->values()->all();
            $componentEvidence['cross_platform'] = [
                'source' => 'group',
                'score' => $components['cross_platform'],
                'platform_count' => $sourceCount,
                'platforms' => $platforms,
                'reason' => 'Cross-platform '.$this->formatScore($components['cross_platform']).'/10'
                    .' (platform_count='.$sourceCount.'; platforms='.implode(',', $platforms).')',
            ];
        }
        $weights = [
            'relevance' => 25,
            'freshness_growth' => 15,
            'interaction' => 15,
            'relative' => 15,
            'cross_platform' => 10,
            'keyword_hits' => 10,
            'data_quality' => 10,
        ];
        $availableWeight = collect($components)
            ->filter(fn (?float $score) => $score !== null)
            ->keys()
            ->sum(fn (string $key) => $weights[$key]);
        $total = $availableWeight > 0
            ? round(min(100, array_sum(array_filter($components, is_numeric(...))) / $availableWeight * 100), 2)
            : 0.0;

        return [
            'total' => $total,
            'tier' => match (true) {
                $total >= 85 => 'T3',
                $total >= 70 => 'T2',
                $total >= 55 => 'T1',
                default => 'T0',
            },
            'components' => $components,
            'component_evidence' => $componentEvidence,
            'reason' => $this->aggregateReason($group, $componentEvidence),
        ];
    }

    /**
     * @param  Collection<int, array{discovery: TopicRadarDiscovery, score: array}>  $scored
     * @return array<string, mixed>|null
     */
    private function analyze(TopicRadarRule $rule, Collection $scored): ?array
    {
        try {
            $integration = AiApiIntegration::requireDefault(AiApiIntegration::CATEGORY_CHAT);
            $apiKey = trim((string) ($integration?->api_key ?: config('ai_gateway.yunwu_api_key')));
            if ($integration === null || $apiKey === '') {
                return null;
            }

            $url = rtrim((string) $integration->base_url, '/')
                .'/'.ltrim((string) ($integration->endpoint_path ?: '/chat/completions'), '/');
            $payload = [
                'rule' => [
                    'name' => $rule->name,
                    'keywords' => $rule->keywords ?: [],
                ],
                'evidence' => $scored->map(fn (array $item) => [
                    'title' => $item['discovery']->title,
                    'summary' => $item['discovery']->summary,
                    'platform' => $item['discovery']->source_platform,
                    'metrics' => $item['discovery']->metrics ?: [],
                    'score' => $item['score']['total'],
                ])->values()->all(),
            ];
            $response = $this->http($apiKey)->post($url, [
                'model' => $integration->model ?: config('ai_gateway.default_chat_model', 'gpt-5.5'),
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'Summarize only the supplied evidence as JSON with title, summary, audience, pain_points, and keywords. Do not invent facts.',
                    ],
                    ['role' => 'user', 'content' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
                ],
                'temperature' => 0.2,
                'response_format' => ['type' => 'json_object'],
            ]);
            if (! $response->successful()) {
                return null;
            }

            $raw = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
            $raw = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', $raw);
            $analysis = json_decode((string) $raw, true);
            if (! is_array($analysis) || trim((string) ($analysis['title'] ?? '')) === '') {
                return null;
            }

            return [
                'title' => mb_substr(trim((string) $analysis['title']), 0, 500),
                'summary' => filled($analysis['summary'] ?? null) ? trim((string) $analysis['summary']) : null,
                'audience' => $this->stringList($analysis['audience'] ?? []),
                'pain_points' => $this->stringList($analysis['pain_points'] ?? []),
                'keywords' => $this->stringList($analysis['keywords'] ?? []),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    private function http(string $apiKey): PendingRequest
    {
        $request = Http::connectTimeout(10)->timeout(60)->withToken($apiKey);
        $proxy = trim((string) config('ai_gateway.proxy', ''));

        return $proxy === '' ? $request : $request->withOptions([
            'proxy' => $proxy,
            'curl' => [CURLOPT_NOPROXY => ''],
        ]);
    }

    private function titlesOverlap(?string $left, ?string $right): bool
    {
        $left = $this->normalizeTitle((string) $left);
        $right = $this->normalizeTitle((string) $right);
        if ($left === '' || $right === '') {
            return false;
        }
        if ($left === $right) {
            return true;
        }

        $leftTokens = $this->tokens($left);
        $rightTokens = $this->tokens($right);
        $minimum = min(count($leftTokens), count($rightTokens));
        if ($minimum < 2) {
            return false;
        }

        return count(array_intersect($leftTokens, $rightTokens)) / $minimum >= 0.75;
    }

    private function normalizeTitle(string $title): string
    {
        $title = mb_strtolower(html_entity_decode(strip_tags($title)));
        $title = preg_replace('/[\p{P}\p{S}\s]+/u', ' ', $title);

        return trim((string) $title);
    }

    /**
     * @return array<int, string>
     */
    private function tokens(string $title): array
    {
        $tokens = [];
        foreach (preg_split('/\s+/u', $title, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $segment) {
            if (preg_match('/\p{Han}/u', $segment) === 1 && mb_strlen($segment) > 2) {
                for ($index = 0; $index < mb_strlen($segment) - 1; $index++) {
                    $tokens[] = mb_substr($segment, $index, 2);
                }
            } else {
                $tokens[] = $segment;
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @param  Collection<int, TopicRadarDiscovery>  $group
     * @return array<int, string>
     */
    private function fallbackKeywords(TopicRadarRule $rule, Collection $group): array
    {
        $text = mb_strtolower($group->pluck('title')->merge($group->pluck('summary'))->filter()->implode(' '));
        $ruleHits = collect($rule->keywords ?: [])->filter(
            fn (mixed $keyword) => is_string($keyword) && trim($keyword) !== '' && mb_stripos($text, trim($keyword)) !== false
        );
        $evidenceHits = $group->flatMap(fn (TopicRadarDiscovery $discovery) => array_merge(
            (array) data_get($discovery->raw_snapshot, 'keyword_hits', []),
            (array) data_get($discovery->raw_snapshot, 'hashtags', []),
        ));

        return $ruleHits->merge($evidenceHits)
            ->filter(fn (mixed $keyword) => is_string($keyword) && trim($keyword) !== '')
            ->map(fn (string $keyword) => trim($keyword))
            ->unique(fn (string $keyword) => mb_strtolower($keyword))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, TopicRadarDiscovery>  $group
     * @param  array<string, array<string, mixed>|null>  $componentEvidence
     */
    private function aggregateReason(Collection $group, array $componentEvidence): string
    {
        $platforms = $group->pluck('source_platform')->filter()->unique()->sort()->values();
        $prefix = 'evidence_count='.$group->count()
            .'; platform_count='.$platforms->count()
            .'; platforms='.($platforms->isEmpty() ? 'none' : $platforms->implode(','));
        $parts = collect($componentEvidence)
            ->filter()
            ->map(function (array $evidence, string $key): string {
                $source = $evidence['source'] === 'group'
                    ? 'group'
                    : 'discovery_id='.$evidence['discovery_id'].' title='.(string) $evidence['title'];

                return $key.' from '.$source.': '.$evidence['reason'];
            })
            ->values()
            ->all();

        return implode('; ', [$prefix, ...$parts]);
    }

    private function formatScore(float $score): string
    {
        return rtrim(rtrim(number_format($score, 2, '.', ''), '0'), '.');
    }

    /**
     * @return array<int, string>
     */
    private function stringList(mixed $value): array
    {
        return collect(is_array($value) ? $value : [$value])
            ->filter(fn (mixed $item) => is_string($item) && trim($item) !== '')
            ->map(fn (string $item) => trim($item))
            ->unique()
            ->values()
            ->all();
    }
}
