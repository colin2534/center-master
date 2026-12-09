<?php

namespace App\Services;

use App\Jobs\ScanTopicRadarRule;
use App\Models\ContentMaterial;
use App\Models\ContentSource;
use App\Models\ContentTrendTopic;
use App\Models\TopicRadarCandidate;
use App\Models\TopicRadarDiscovery;
use App\Models\TopicRadarKeyword;
use App\Models\TopicRadarRule;
use App\Models\TopicRadarRun;
use App\Models\TopicRadarTopic;
use App\Models\TopicRadarRunStep;
use App\Models\User;
use App\Services\TopicRadar\StoredTopicRadarDiscoveryProvider;
use App\Services\TopicRadar\TikHubTopicRadarDiscoveryProvider;
use App\Services\TopicRadar\TopicRadarClusterer;
use App\Services\TopicRadar\TopicRadarKeywordService;
use App\Services\TopicRadar\TopicRadarScorer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class TopicRadarService
{
    public const SOURCE_STEPS = [
        'source_douyin' => 'douyin',
        'source_xiaohongshu' => 'xiaohongshu',
        'source_wechat' => 'wechat',
        'source_hot_lists' => 'hot_lists',
        'source_tracked_accounts' => 'tracked_accounts',
    ];

    public const PIPELINE_STEPS = ['normalize', 'score', 'cluster'];

    public function __construct(
        private readonly StoredTopicRadarDiscoveryProvider $storedDiscoveryProvider,
        private readonly TikHubTopicRadarDiscoveryProvider $activeDiscoveryProvider,
        private readonly TopicRadarKeywordService $keywordService,
        private readonly TopicRadarScorer $scorer,
        private readonly TopicRadarClusterer $clusterer,
    ) {}

    public function storedDiscoveries(TopicRadarRule $rule): array
    {
        return $this->storedDiscoveryProvider->discover($rule);
    }

    public function dispatchScan(User $user, Collection $rules, string $trigger): TopicRadarRun
    {
        $rules = $rules
            ->filter(fn (mixed $rule) => $rule instanceof TopicRadarRule
                && (int) $rule->user_id === (int) $user->id
                && $rule->enabled)
            ->values();

        if ($rules->isEmpty()) {
            throw ValidationException::withMessages(['rule_id' => 'No enabled topic radar rule was found.']);
        }

        $runs = $rules->map(fn (TopicRadarRule $rule) => $this->dispatchRule($rule, $trigger));

        return $runs->first();
    }

    /**
     * @param  array<int, string>  $stepKeys
     */
    public function retryFailedSources(User $user, TopicRadarRun $run, array $stepKeys): TopicRadarRun
    {
        if ((int) $run->user_id !== (int) $user->id) {
            abort(404);
        }

        $stepKeys = collect($stepKeys)->filter(fn (mixed $stepKey) => is_string($stepKey))->unique()->values()->all();
        $failedKeys = $run->steps()
            ->where('status', 'failed')
            ->whereIn('step_key', array_keys(self::SOURCE_STEPS))
            ->pluck('step_key')
            ->all();

        if ($stepKeys === [] || array_diff($stepKeys, $failedKeys) !== []) {
            throw ValidationException::withMessages([
                'step_keys' => 'Only failed source steps can be retried.',
            ]);
        }

        [$lock, $owner] = $this->acquireRuleLock((int) $run->user_id, (int) $run->topic_radar_rule_id, $run->id);

        try {
            DB::transaction(function () use ($run, $stepKeys): void {
                $run->steps()->whereIn('step_key', [...$stepKeys, ...self::PIPELINE_STEPS])->update([
                    'status' => 'pending',
                    'input_count' => 0,
                    'output_count' => 0,
                    'error_count' => 0,
                    'cost' => 0,
                    'error_message' => null,
                    'metadata' => null,
                    'started_at' => null,
                    'finished_at' => null,
                    'updated_at' => now(),
                ]);
                $run->forceFill([
                    'status' => 'queued',
                    'error_message' => null,
                    'finished_at' => null,
                ])->save();
            });

            $this->dispatchRunJob($run->id, $owner, $stepKeys);
        } catch (Throwable $exception) {
            $lock->release();
            throw $exception;
        }

        return $run->fresh('steps');
    }

    /**
     * @param  array<int, string>|null  $stepKeys
     */
    public function executeRun(int $runId, ?array $stepKeys = null): void
    {
        $run = TopicRadarRun::query()->with('steps')->find($runId);
        if ($run === null) {
            return;
        }

        $rule = TopicRadarRule::query()->find($run->topic_radar_rule_id);
        if ($rule === null) {
            $this->failRun($run);

            return;
        }

        $selectedSourceSteps = $stepKeys === null ? array_keys(self::SOURCE_STEPS) : $stepKeys;
        $run->forceFill([
            'status' => 'running',
            'started_at' => $run->started_at ?: now(),
            'finished_at' => null,
        ])->save();

        try {
            $keywords = $this->searchKeywords($rule);
            $incoming = collect();

            foreach (self::SOURCE_STEPS as $stepKey => $source) {
                if (! in_array($stepKey, $selectedSourceSteps, true)) {
                    continue;
                }

                if ($this->sourceIsDisabled($rule, $source)) {
                    $this->finishStep($run, $stepKey, 'skipped');

                    continue;
                }

                $result = $this->executeSourceStep($run, $rule, $stepKey, $source, $keywords);
                $incoming->push(...$result);
            }

            $persisted = $this->executePipelineStep($run, 'normalize', $incoming->count(), function () use ($rule, $incoming): Collection {
                return $this->persistDiscoveries($rule, $incoming);
            });
            if (! $persisted instanceof Collection) {
                $this->failRun($run);

                return;
            }

            // Keep all retrieved works available for inspection, even when keywords do not match literally.
            $relevant = $persisted->values();

            $scored = $this->executePipelineStep($run, 'score', $relevant->count(), function () use ($rule, $relevant): Collection {
                return $relevant->map(fn (TopicRadarDiscovery $discovery) => $this->scorer->score($discovery, $rule));
            });
            if (! $scored instanceof Collection) {
                $this->failRun($run);

                return;
            }

            $topics = $this->executePipelineStep($run, 'cluster', $relevant->count(), function () use ($rule, $relevant): Collection {
                $topics = $this->clusterer->cluster($rule, $relevant);
                $legacy = $this->legacyCandidates($rule);

                return collect([
                    'topics' => $topics,
                    'legacy' => $legacy,
                ]);
            });
            if (! $topics instanceof Collection) {
                $this->failRun($run);

                return;
            }

            $clusterResult = $topics;
            $topicCount = $clusterResult->get('topics') instanceof Collection ? $clusterResult->get('topics')->count() : 0;
            $legacy = $clusterResult->get('legacy', []);
            $candidateCount = collect($legacy['candidates'] ?? [])->count();
            $clusterStep = $run->steps()->where('step_key', 'cluster')->first();
            $clusterStep?->forceFill([
                'output_count' => $topicCount,
                'metadata' => [
                    'topic_count' => $topicCount,
                    'candidate_count' => $candidateCount,
                    'diagnostics' => $legacy['diagnostics'] ?? [],
                ],
            ])->save();

            $this->completeRun($run, $rule, $candidateCount, $topicCount);
        } catch (Throwable) {
            $this->failRun($run);
        }
    }

    public function releaseRunLock(int $runId, ?string $owner): void
    {
        if ($owner === null) {
            return;
        }

        $run = TopicRadarRun::query()->find($runId);
        if ($run !== null) {
            Cache::restoreLock($this->lockKey((int) $run->user_id, (int) $run->topic_radar_rule_id), $owner)->release();
        }
    }

    public function runProgress(TopicRadarRun $run): array
    {
        $steps = $run->steps()->orderBy('id')->get();
        $completedSteps = $steps->whereIn('status', ['completed', 'skipped', 'failed'])->count();
        $clusterMetadata = $steps->firstWhere('step_key', 'cluster')?->metadata ?: [];
        $candidates = $run->topic_radar_rule_id
            ? TopicRadarCandidate::query()
                ->where('user_id', $run->user_id)
                ->where('topic_radar_rule_id', $run->topic_radar_rule_id)
                ->with('rule:id,name')
                ->latest('last_seen_at')
                ->limit(100)
                ->get()
            : collect();

        return [
            'id' => $run->id,
            'run_id' => $run->id,
            'rule_id' => $run->topic_radar_rule_id,
            'trigger' => $run->trigger,
            'status' => $run->status,
            'progress' => $steps->isEmpty() ? 0 : (int) floor(($completedSteps / $steps->count()) * 100),
            'scanned' => (int) $run->scanned_count,
            'selected' => (int) $run->selected_count,
            'diagnostics' => $clusterMetadata['diagnostics'] ?? [],
            'candidates' => $candidates->map(fn (TopicRadarCandidate $candidate) => $this->candidateArray($candidate))->all(),
            'counts' => [
                'scanned' => (int) $run->scanned_count,
                'selected' => (int) $run->selected_count,
                'total_steps' => $steps->count(),
                'completed_steps' => $completedSteps,
                'failed_steps' => $steps->where('status', 'failed')->count(),
            ],
            'costs' => [
                'total' => round((float) $steps->sum('cost'), 6),
                'request_count' => (int) $steps->sum(fn (TopicRadarRunStep $step) => data_get($step->metadata, 'request_count', 0)),
            ],
            'error' => $this->sanitizedRunError($run),
            'started_at' => $run->started_at?->toDateTimeString(),
            'finished_at' => $run->finished_at?->toDateTimeString(),
            'steps' => $steps->map(fn (TopicRadarRunStep $step) => [
                'step_key' => $step->step_key,
                'status' => $step->status,
                'input_count' => $step->input_count,
                'output_count' => $step->output_count,
                'error_count' => $step->error_count,
                'cost' => (float) $step->cost,
                'error' => $this->sanitizedStepError($step),
                'metadata' => $step->metadata ?: [],
                'started_at' => $step->started_at?->toDateTimeString(),
                'finished_at' => $step->finished_at?->toDateTimeString(),
            ])->all(),
        ];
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
            $result = $this->legacyCandidates($rule);

            $rule->forceFill(['last_run_at' => now()])->save();
            $run->forceFill([
                'status' => 'completed',
                'scanned_count' => $result['scanned'],
                'selected_count' => $result['selected'],
                'finished_at' => now(),
            ])->save();

            return ['run_id' => $run->id, ...$result];
        } catch (Throwable $exception) {
            $run->forceFill([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
                'finished_at' => now(),
            ])->save();
            throw $exception;
        }
    }

    private function dispatchRule(TopicRadarRule $rule, string $trigger): TopicRadarRun
    {
        [$lock, $owner] = $this->acquireRuleLock((int) $rule->user_id, (int) $rule->id);

        try {
            $run = DB::transaction(function () use ($rule, $trigger): TopicRadarRun {
                $run = TopicRadarRun::query()->create([
                    'user_id' => $rule->user_id,
                    'topic_radar_rule_id' => $rule->id,
                    'trigger' => $trigger,
                    'status' => 'queued',
                    'scoring_version' => 'v1',
                    'config_snapshot' => $rule->only([
                        'id', 'name', 'keywords', 'excluded_keywords', 'platforms', 'recommended_formats',
                        'minimum_interactions', 'lookback_days', 'version',
                    ]),
                    'started_at' => now(),
                ]);

                foreach ([...array_keys(self::SOURCE_STEPS), ...self::PIPELINE_STEPS] as $stepKey) {
                    $run->steps()->create([
                        'step_key' => $stepKey,
                        'status' => 'pending',
                    ]);
                }

                return $run;
            });

            $this->dispatchRunJob($run->id, $owner);
        } catch (Throwable $exception) {
            $lock->release();
            throw $exception;
        }

        return $run->fresh('steps');
    }

    private function acquireRuleLock(int $userId, int $ruleId, ?int $ignoredRunId = null): array
    {
        $alreadyRunning = TopicRadarRun::query()
            ->where('user_id', $userId)
            ->where('topic_radar_rule_id', $ruleId)
            ->whereIn('status', ['queued', 'running'])
            ->when($ignoredRunId, fn ($query) => $query->whereKeyNot($ignoredRunId))
            ->exists();
        if ($alreadyRunning) {
            throw new ConflictHttpException('A topic radar scan is already in progress.');
        }

        $lock = Cache::lock($this->lockKey($userId, $ruleId), 3600);
        if (! $lock->get()) {
            throw new ConflictHttpException('A topic radar scan is already in progress.');
        }

        return [$lock, $lock->owner()];
    }

    /**
     * @param  array<int, string>|null  $stepKeys
     */
    private function dispatchRunJob(int $runId, ?string $owner, ?array $stepKeys = null): void
    {
        $connection = (string) (config('topic_radar.queue.connection') ?: config('queue.default'));
        if ($connection === 'sync' || $connection === 'background') {
            $connection = 'database';
        }

        ScanTopicRadarRule::dispatch($runId, $owner, $stepKeys)
            ->onConnection($connection)
            ->onQueue((string) config('topic_radar.queue.name', 'topic-radar'));
    }

    private function lockKey(int $userId, int $ruleId): string
    {
        return "topic-radar:scan:{$userId}:{$ruleId}";
    }

    /**
     * @return Collection<int, TopicRadarKeyword>
     */
    private function searchKeywords(TopicRadarRule $rule): Collection
    {
        $this->keywordService->recordSuggestions($rule, []);

        return TopicRadarKeyword::query()
            ->where('user_id', $rule->user_id)
            ->where('topic_radar_rule_id', $rule->id)
            ->where('status', 'active')
            ->orderByDesc('weight')
            ->orderBy('id')
            ->limit(30)
            ->get();
    }

    private function sourceIsDisabled(TopicRadarRule $rule, string $source): bool
    {
        if (! in_array($source, ['douyin', 'xiaohongshu', 'wechat'], true)) {
            return false;
        }

        $platforms = array_values(array_filter($rule->platforms ?: []));

        return $platforms !== [] && ! in_array($source, $platforms, true);
    }

    /**
     * @param  Collection<int, TopicRadarKeyword>  $keywords
     * @return array<int, array<string, mixed>>
     */
    private function executeSourceStep(
        TopicRadarRun $run,
        TopicRadarRule $rule,
        string $stepKey,
        string $source,
        Collection $keywords,
    ): array {
        $step = $this->startStep($run, $stepKey, $source === 'hot_lists' || $source === 'tracked_accounts' ? 1 : $keywords->count());
        $requestCount = 0;
        $discoveries = [];
        $searchErrors = 0;
        $balanceExhausted = false;
        $expanded = [];

        try {
            if ($source === 'hot_lists') {
                $requestCount = 1;
                $discoveries = $this->storedDiscoveryProvider->hotLists($rule);
            } elseif ($source === 'tracked_accounts') {
                $requestCount = 1;
                $discoveries = $this->storedDiscoveryProvider->trackedSources($rule);
            } else {
                $queue = $keywords->values()->all();
                $seen = collect($queue)->pluck('keyword')->map(fn ($value) => mb_strtolower(trim((string) $value)))->all();
                for ($index = 0; $index < count($queue); $index++) {
                    $keyword = $queue[$index];
                    $requestCount++;
                    try {
                        $result = $this->activeDiscoveryProvider->search($rule, $keyword, $source);
                    } catch (\App\Services\TopicRadar\TopicRadarBalanceException) {
                        $searchErrors++;
                        $balanceExhausted = true;
                        break;
                    } catch (Throwable) {
                        $searchErrors++;
                        continue;
                    }
                    foreach ($result['discoveries'] ?? [] as $discovery) {
                        $discovery['raw']['search_keyword'] = $keyword->keyword;
                        $discoveries[] = $discovery;
                    }
                    $this->keywordService->recordSuggestions(
                        $rule,
                        $result['suggested_keywords'] ?? [],
                        'platform_suggestion',
                        ['platform' => $source],
                    );
                    foreach ($result['suggested_keywords'] ?? [] as $suggestion) {
                        $suggestion = trim((string) $suggestion);
                        if ($suggestion === '' || in_array(mb_strtolower($suggestion), $seen, true) || count($expanded) >= 2) continue;
                        if (collect($rule->excluded_keywords ?: [])->contains(fn ($word) => $word !== '' && mb_stripos($suggestion, $word) !== false)) continue;
                        $seen[] = mb_strtolower($suggestion);
                        $expanded[] = $suggestion;
                        $queue[] = new TopicRadarKeyword(['keyword' => $suggestion]);
                    }
                }
            }

            $costPerRequest = (float) config("topic_radar.discovery.costs.{$source}", 0);
            $step->forceFill([
                'status' => $balanceExhausted || ($searchErrors === $requestCount && $requestCount > 0) ? 'failed' : 'completed',
                'output_count' => count($discoveries),
                'error_count' => $searchErrors,
                'error_message' => $balanceExhausted ? \App\Services\TopicRadar\TopicRadarBalanceException::MESSAGE : ($searchErrors > 0 ? '部分关键词搜索失败，已保留成功结果。' : null),
                'cost' => round($requestCount * $costPerRequest, 6),
                'metadata' => [
                    'request_count' => $requestCount,
                    'cost_per_request' => $costPerRequest,
                    'expanded_keywords' => $expanded,
                ],
                'finished_at' => now(),
            ])->save();

            return $discoveries;
        } catch (Throwable) {
            $costPerRequest = (float) config("topic_radar.discovery.costs.{$source}", 0);
            $step->forceFill([
                'status' => 'failed',
                'error_count' => 1,
                'cost' => round($requestCount * $costPerRequest, 6),
                'error_message' => 'This source is temporarily unavailable.',
                'metadata' => [
                    'request_count' => $requestCount,
                    'cost_per_request' => $costPerRequest,
                ],
                'finished_at' => now(),
            ])->save();

            return [];
        }
    }

    private function executePipelineStep(TopicRadarRun $run, string $stepKey, int $inputCount, callable $callback): mixed
    {
        $step = $this->startStep($run, $stepKey, $inputCount);

        try {
            $result = $callback();
            $outputCount = $result instanceof Collection ? $result->count() : 0;
            $step->forceFill([
                'status' => 'completed',
                'output_count' => $outputCount,
                'finished_at' => now(),
            ])->save();

            return $result;
        } catch (Throwable) {
            $step->forceFill([
                'status' => 'failed',
                'error_count' => 1,
                'error_message' => 'This processing step could not be completed.',
                'finished_at' => now(),
            ])->save();

            return null;
        }
    }

    private function startStep(TopicRadarRun $run, string $stepKey, int $inputCount): TopicRadarRunStep
    {
        $step = $run->steps()->where('step_key', $stepKey)->firstOrFail();
        $step->forceFill([
            'status' => 'running',
            'input_count' => $inputCount,
            'output_count' => 0,
            'error_count' => 0,
            'cost' => 0,
            'error_message' => null,
            'metadata' => null,
            'started_at' => now(),
            'finished_at' => null,
        ])->save();

        return $step;
    }

    private function finishStep(TopicRadarRun $run, string $stepKey, string $status): void
    {
        $step = $this->startStep($run, $stepKey, 0);
        $step->forceFill([
            'status' => $status,
            'metadata' => ['request_count' => 0, 'cost_per_request' => 0],
            'finished_at' => now(),
        ])->save();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $incoming
     * @return Collection<int, TopicRadarDiscovery>
     */
    private function persistDiscoveries(TopicRadarRule $rule, Collection $incoming): Collection
    {
        return $incoming
            ->filter(fn (mixed $item) => is_array($item) && filled($item['identity_hash'] ?? null))
            ->map(function (array $item) use ($rule): TopicRadarDiscovery {
                $discovery = TopicRadarDiscovery::query()->firstOrNew([
                    'user_id' => $rule->user_id,
                    'topic_radar_rule_id' => $rule->id,
                    'identity_hash' => $item['identity_hash'],
                ]);
                $discovery->fill([
                    'user_id' => $rule->user_id,
                    'topic_radar_rule_id' => $rule->id,
                    'content_material_id' => data_get($item, 'raw.raw.content_material_id'),
                    'source_platform' => $item['platform'],
                    'source_type' => $item['source_type'],
                    'external_id' => $item['external_id'] ?? null,
                    'content_type' => data_get($item, 'raw.content_type'),
                    'title' => $item['title'] ?? null,
                    'summary' => $item['summary'] ?? null,
                    'content' => data_get($item, 'raw.content'),
                    'source_url' => $item['url'] ?? null,
                    'author_name' => $item['author_name'] ?? null,
                    'author_external_id' => $item['author_external_id'] ?? null,
                    'metrics' => $item['metrics'] ?? [],
                    'raw_snapshot' => $item['raw'] ?? [],
                    'status' => $discovery->exists ? $discovery->status : 'pending',
                    'published_at' => $item['published_at'] ?? null,
                    'first_seen_at' => $discovery->exists ? $discovery->first_seen_at : now(),
                    'last_seen_at' => now(),
                ]);
                $discovery->save();

                return $discovery;
            })
            ->unique('id')
            ->values();
    }

    private function completeRun(TopicRadarRun $run, TopicRadarRule $rule, int $candidateCount, int $topicCount): void
    {
        $sourceSteps = $run->steps()->whereIn('step_key', array_keys(self::SOURCE_STEPS))->get();
        $failedSources = $sourceSteps->filter(fn ($step) => $step->status === 'failed' || (int) $step->error_count > 0)->count();
        $successfulSources = $sourceSteps->where('status', 'completed')->count();
        $status = $failedSources === 0
            ? 'completed'
            : ($successfulSources > 0 ? 'partial_success' : 'failed');
        $scannedCount = TopicRadarDiscovery::query()
            ->where('user_id', $rule->user_id)
            ->where('topic_radar_rule_id', $rule->id)
            ->count();

        $run->forceFill([
            'status' => $status,
            'scanned_count' => $scannedCount,
            'selected_count' => max($candidateCount, $topicCount),
            'error_message' => $status === 'partial_success' ? 'One or more sources could not be scanned.' : null,
            'finished_at' => now(),
        ])->save();
        $rule->forceFill(['last_run_at' => now()])->save();
    }

    private function failRun(TopicRadarRun $run): void
    {
        $run->forceFill([
            'status' => 'failed',
            'error_message' => 'The scan could not be completed.',
            'finished_at' => now(),
        ])->save();
    }

    private function sanitizedRunError(TopicRadarRun $run): ?string
    {
        if ($run->error_message === null) {
            return null;
        }

        return $run->status === 'partial_success'
            ? 'One or more sources could not be scanned.'
            : 'The scan could not be completed.';
    }

    private function sanitizedStepError(TopicRadarRunStep $step): ?string
    {
        if ($step->error_message === null) {
            return null;
        }

        if ($step->error_message === \App\Services\TopicRadar\TopicRadarBalanceException::MESSAGE) return $step->error_message;

        return array_key_exists($step->step_key, self::SOURCE_STEPS)
            ? '该来源暂时不可用，请稍后重试。'
            : '该处理步骤未完成，请稍后重试。';
    }

    private function legacyCandidates(TopicRadarRule $rule): array
    {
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

        return [
            'scanned' => $materials->count() + $trends->count(),
            'selected' => $candidates->count(),
            'diagnostics' => $diagnostics,
            'candidates' => $candidates->map(fn (TopicRadarCandidate $candidate) => $this->candidateArray($candidate))->all(),
        ];
    }

    public function dashboard(int $userId, ?string $status = null): array
    {
        $topicQuery = TopicRadarTopic::query()
            ->where('user_id', $userId)
            ->with(['rule:id,name,recommended_formats', 'discoveries' => fn ($query) => $query->orderByDesc('topic_radar_discoveries.last_seen_at')])
            ->latest('total_score')
            ->latest('last_seen_at');

        if ($status) {
            $topicQuery->whereIn('status', $status === 'pending' ? ['pending', 'analysis_pending'] : [$status]);
        }

        $topics = $topicQuery->limit(300)->get();
        $legacyQuery = TopicRadarCandidate::query()
            ->where('user_id', $userId)
            ->with('rule:id,name')
            ->latest('total_score')
            ->latest('last_seen_at');
        if ($status) {
            $legacyQuery->where('status', $status);
        }
        $legacyCandidates = $legacyQuery->limit(100)->get();
        $legacyMaterialIds = $legacyCandidates->pluck('content_material_id')->filter()->all();
        $visibleCandidates = $legacyCandidates
            ->map(fn (TopicRadarCandidate $candidate) => $this->candidateArray($candidate))
            ->concat($topics
                ->filter(fn (TopicRadarTopic $topic) => ! in_array($topic->discoveries->first()?->content_material_id, $legacyMaterialIds, true))
                ->map(fn (TopicRadarTopic $topic) => $this->topicArray($topic)))
            ->sortByDesc('total_score')
            ->values();
        $today = now()->startOfDay();

        return [
            'rules' => TopicRadarRule::query()
                ->where('user_id', $userId)
                ->withCount(['topics as candidates_count' => fn ($query) => $query->where('scores->components->relevance', '>', 0)])
                ->latest('id')
                ->get(),
            'candidates' => $visibleCandidates->all(),
            'discoveries' => TopicRadarDiscovery::query()
                ->where('user_id', $userId)
                ->with('rule:id,name')
                ->latest('last_seen_at')
                ->limit(1000)
                ->get()
                ->map(fn (TopicRadarDiscovery $item) => [
                    'id' => $item->id, 'rule_id' => $item->topic_radar_rule_id,
                    'rule_name' => $item->rule?->name, 'title' => $item->title,
                    'summary' => $item->summary, 'source_platform' => $item->source_platform,
                    'source_type' => $item->source_type, 'source_url' => $item->source_url,
                    'search_keyword' => data_get($item->raw_snapshot, 'search_keyword'),
                    'author_name' => $item->author_name, 'metrics' => $item->metrics,
                    'published_at' => $item->published_at?->toDateTimeString(),
                    'last_seen_at' => $item->last_seen_at?->toDateTimeString(),
                ])->all(),
            'stats' => [
                'today_candidates' => TopicRadarTopic::query()->where('user_id', $userId)->where('scores->components->relevance', '>', 0)->where('last_seen_at', '>=', $today)->count(),
                'priority_candidates' => TopicRadarTopic::query()->where('user_id', $userId)->where('scores->components->relevance', '>', 0)->where('total_score', '>=', 55)->whereNotIn('status', ['irrelevant'])->count(),
                'abnormal_posts' => TopicRadarTopic::query()->where('user_id', $userId)->where('scores->components->relevance', '>', 0)->where('scores->components->relative', '>=', 8)->count(),
                'adopted_candidates' => TopicRadarTopic::query()->where('user_id', $userId)->where('scores->components->relevance', '>', 0)->where('status', 'adopted')->count(),
            ],
            'latest_run' => TopicRadarRun::query()->where('user_id', $userId)->latest('id')->first(),
            'runs' => TopicRadarRun::query()
                ->where('user_id', $userId)
                ->latest('id')
                ->limit(10)
                ->get()
                ->map(fn (TopicRadarRun $run) => $this->runProgress($run))
                ->all(),
            'data_stats' => [
                'materials' => ContentMaterial::query()->where('user_id', $userId)->count(),
                'sources' => ContentSource::query()->where('user_id', $userId)->where('enabled', true)->count(),
                'trend_topics' => ContentTrendTopic::query()->count(),
            ],
        ];
    }

    public function topicArray(TopicRadarTopic $topic): array
    {
        $representative = $topic->discoveries->sortByDesc('last_seen_at')->first();
        $scores = $topic->scores ?: [];
        $components = $scores['components'] ?? [];
        $platforms = $topic->discoveries->pluck('source_platform')->filter()->unique()->values();

        return [
            'id' => $topic->id,
            'entity_type' => 'topic',
            'rule_id' => $topic->topic_radar_rule_id,
            'rule_name' => $topic->rule?->name,
            'content_material_id' => $representative?->content_material_id,
            'source_type' => 'topic',
            'source_platform' => $platforms->count() === 1 ? $platforms->first() : 'multi',
            'title' => $topic->title,
            'summary' => $topic->summary,
            'source_url' => $representative?->source_url,
            'author_name' => $representative?->author_name,
            'total_score' => (float) $topic->total_score,
            'relative_ratio' => null,
            'growth_rate' => null,
            'tier' => $scores['tier'] ?? ($topic->total_score >= 70 ? 'T3' : ($topic->total_score >= 55 ? 'T2' : ($topic->total_score >= 40 ? 'T1' : 'T0'))),
            'scores' => $scores,
            'evidence' => [
                'keyword_hits' => $topic->keywords ?: [],
                'evidence_count' => (int) $topic->evidence_count,
                'source_count' => (int) $topic->source_count,
                'platforms' => $platforms->all(),
            ],
            'recommendation_reason' => $topic->summary ?: ($scores['reason'] ?? '根据采集证据聚类形成的候选选题。'),
            'adaptation_direction' => collect($topic->rule?->recommended_formats ?: [])->filter()->implode('、'),
            'recommended_formats' => $topic->rule?->recommended_formats ?: [],
            'status' => $topic->status === 'analysis_pending' ? 'pending' : $topic->status,
            'first_seen_at' => $topic->first_seen_at?->toDateTimeString(),
            'last_seen_at' => $topic->last_seen_at?->toDateTimeString(),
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
        if ($score >= 85 || ($relativeRatio !== null && $relativeRatio >= 8)) {
            return 'T3';
        }
        if ($score >= 70 || ($relativeRatio !== null && $relativeRatio >= 4)) {
            return 'T2';
        }
        if ($score >= 55 || ($relativeRatio !== null && $relativeRatio >= 2)) {
            return 'T1';
        }

        return 'T0';
    }

    private function materialReason(array $hits, float $engagement, ?float $ratio, ?float $growth): string
    {
        $parts = ['命中 '.implode('、', $hits), '加权互动 '.number_format($engagement, 0)];
        if ($ratio !== null) {
            $parts[] = '达到账号常态的 '.$ratio.' 倍';
        }
        if ($growth !== null) {
            $parts[] = '每小时新增互动约 '.number_format($growth, 0);
        }

        return implode('；', $parts).'。';
    }
}
