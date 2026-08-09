<?php

namespace App\Services\TopicRadar;

use App\Models\AiApiIntegration;
use App\Models\TopicRadarDiscovery;
use App\Models\TopicRadarRule;
use App\Models\TopicRadarTopic;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class TopicRadarClusterer
{
    public function __construct(private readonly TopicRadarScorer $scorer) {}

    /**
     * @param  Collection<int, TopicRadarDiscovery>  $discoveries
     * @return Collection<int, TopicRadarTopic>
     */
    public function cluster(TopicRadarRule $rule, Collection $discoveries): Collection
    {
        $discoveries = $discoveries
            ->filter(fn (mixed $discovery) => $discovery instanceof TopicRadarDiscovery
                && $discovery->exists
                && (int) $discovery->user_id === (int) $rule->user_id
                && (int) $discovery->topic_radar_rule_id === (int) $rule->id)
            ->sortBy(fn (TopicRadarDiscovery $discovery) => [$discovery->id, $discovery->identity_hash])
            ->values();

        return collect($this->groups($discoveries))->map(
            fn (Collection $group) => $this->storeGroup($rule, $group)
        )->values();
    }

    /**
     * @param  Collection<int, TopicRadarDiscovery>  $discoveries
     * @return array<int, Collection<int, TopicRadarDiscovery>>
     */
    private function groups(Collection $discoveries): array
    {
        $groups = [];
        foreach ($discoveries as $discovery) {
            $matchingIndex = null;
            foreach ($groups as $index => $group) {
                if ($group->contains(fn (TopicRadarDiscovery $member) => $this->titlesOverlap($member->title, $discovery->title))) {
                    $matchingIndex = $index;
                    break;
                }
            }

            if ($matchingIndex === null) {
                $groups[] = collect([$discovery]);
            } else {
                $groups[$matchingIndex]->push($discovery);
            }
        }

        return $groups;
    }

    /**
     * @param  Collection<int, TopicRadarDiscovery>  $group
     */
    private function storeGroup(TopicRadarRule $rule, Collection $group): TopicRadarTopic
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
        $analysis = $shortlisted ? $this->analyze($rule, $scored) : null;
        $analysisFailed = $shortlisted && $analysis === null;
        $canonicalTitle = (string) $representative['discovery']->title;
        $canonicalKey = hash('sha256', $this->normalizeTitle((string) $group->first()->title));

        return DB::transaction(function () use (
            $rule,
            $group,
            $scored,
            $representative,
            $aggregate,
            $analysis,
            $analysisFailed,
            $canonicalTitle,
            $canonicalKey,
        ): TopicRadarTopic {
            $topic = TopicRadarTopic::query()->firstOrNew([
                'user_id' => $rule->user_id,
                'topic_radar_rule_id' => $rule->id,
                'canonical_key' => $canonicalKey,
            ]);
            $humanStatus = in_array($topic->status, ['worth_following', 'watching', 'irrelevant', 'adopted'], true);
            $fallbackKeywords = $this->fallbackKeywords($rule, $group);
            $topic->fill([
                'title' => $analysis['title'] ?? ($topic->title ?: $canonicalTitle),
                'summary' => $analysis['summary'] ?? ($topic->summary ?: $representative['discovery']->summary),
                'audience' => $analysis['audience'] ?? ($topic->audience ?: []),
                'pain_points' => $analysis['pain_points'] ?? ($topic->pain_points ?: []),
                'keywords' => $analysis['keywords'] ?? ($topic->keywords ?: $fallbackKeywords),
                'scores' => $aggregate,
                'total_score' => $aggregate['total'],
                'discovery_count' => $group->count(),
                'evidence_count' => $group->count(),
                'source_count' => $group->pluck('source_platform')->filter()->unique()->count(),
                'status' => $humanStatus ? $topic->status : ($analysisFailed ? 'analysis_pending' : 'pending'),
                'first_seen_at' => $topic->first_seen_at ?: ($group->min('first_seen_at') ?: now()),
                'last_seen_at' => $group->max('last_seen_at') ?: now(),
            ])->save();

            $platformCount = $group->pluck('source_platform')->filter()->unique()->count();
            $attachments = $scored->mapWithKeys(function (array $item, int $index) use ($platformCount): array {
                return [$item['discovery']->id => [
                    'relevance_score' => $item['score']['components']['relevance'] ?? 0,
                    'evidence_role' => $index === 0 ? 'original_hit' : ($platformCount > 1 ? 'cross_platform' : 'supporting'),
                ]];
            })->all();
            $topic->discoveries()->syncWithoutDetaching($attachments);

            return $topic->load('discoveries');
        });
    }

    /**
     * @param  Collection<int, array{discovery: TopicRadarDiscovery, score: array}>  $scored
     * @param  Collection<int, TopicRadarDiscovery>  $group
     * @return array{total: float, tier: string, components: array<string, float|null>, reason: string}
     */
    private function aggregateScores(Collection $scored, Collection $group): array
    {
        $keys = ['relevance', 'freshness_growth', 'interaction', 'relative', 'cross_platform', 'keyword_hits', 'data_quality'];
        $components = collect($keys)->mapWithKeys(function (string $key) use ($scored): array {
            $values = $scored->pluck('score.components.'.$key)->filter(fn (mixed $value) => is_numeric($value));

            return [$key => $values->isEmpty() ? null : round((float) $values->max(), 2)];
        })->all();
        $sourceCount = $group->pluck('source_platform')->filter()->unique()->count();
        if ($sourceCount > 1) {
            $components['cross_platform'] = $sourceCount >= 3 ? 10.0 : 7.5;
        }
        $total = round(min(100, array_sum(array_filter($components, is_numeric(...)))), 2);

        return [
            'total' => $total,
            'tier' => match (true) {
                $total >= 85 => 'T3',
                $total >= 70 => 'T2',
                $total >= 55 => 'T1',
                default => 'T0',
            },
            'components' => $components,
            'reason' => $this->aggregateReason($components),
        ];
    }

    /**
     * @param  Collection<int, array{discovery: TopicRadarDiscovery, score: array}>  $scored
     * @return array<string, mixed>|null
     */
    private function analyze(TopicRadarRule $rule, Collection $scored): ?array
    {
        try {
            $integration = AiApiIntegration::defaultFor(AiApiIntegration::CATEGORY_CHAT);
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
     * @param  array<string, float|null>  $components
     */
    private function aggregateReason(array $components): string
    {
        $weights = [
            'relevance' => 25,
            'freshness_growth' => 15,
            'interaction' => 15,
            'relative' => 15,
            'cross_platform' => 10,
            'keyword_hits' => 10,
            'data_quality' => 10,
        ];

        return collect($components)->map(
            fn (?float $score, string $key) => $score === null
                ? $key.' unavailable'
                : $key.' '.rtrim(rtrim(number_format($score, 2, '.', ''), '0'), '.').'/'.$weights[$key]
        )->implode('; ');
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
