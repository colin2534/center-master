# Topic Radar External Loop Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build an active topic-discovery loop that searches Douyin, Xiaohongshu, WeChat, hot lists, and tracked accounts without requiring manually synchronized materials, then groups evidence into actionable topics.

**Architecture:** Keep the existing radar tables readable while introducing separate discovery evidence, semantic topics, dynamic keywords, and run-step progress. Platform adapters normalize external responses into one contract; an asynchronous orchestrator performs search, deduplication, scoring, clustering, and feedback updates. The Vue page consumes topic-level results and polls run progress.

**Tech Stack:** Laravel 12, Eloquent, Laravel Queue/Scheduler, Laravel HTTP client, Pest/PHPUnit, Vue 3, TypeScript, Axios, Tailwind CSS, Lucide Vue, Node test runner.

## Global Constraints

- Existing radar rules, candidates, statuses, and feedback must remain available and migrate without destructive resets.
- Benchmark accounts are one source, never a prerequisite.
- Material library only contains approved materials; raw radar discoveries do not automatically enter it.
- Upstream names, URLs, tokens, and raw errors must not reach user-facing responses.
- One platform failure produces a partially successful run and preserves successful results.
- Search one page per keyword by default; only high-scoring discoveries receive details, transcription, or AI analysis.
- Desktop uses a dense full-width workspace; mobile uses one column and drawers with no overlapping text.
- Creating or editing a topic never starts a paid scan automatically.

---

## File Structure

**Create**

- `database/migrations/2026_08_09_000001_expand_topic_radar_external_loop.php`: additive schema and legacy-data migration.
- `app/Models/TopicRadarDiscovery.php`: normalized external evidence.
- `app/Models/TopicRadarTopic.php`: actionable semantic topic.
- `app/Models/TopicRadarKeyword.php`: seed and expanded keyword lifecycle.
- `app/Models/TopicRadarRunStep.php`: source-level progress.
- `app/Services/TopicRadar/TopicRadarDiscoveryProvider.php`: provider contract.
- `app/Services/TopicRadar/TikHubTopicRadarDiscoveryProvider.php`: Douyin/Xiaohongshu/WeChat active search.
- `app/Services/TopicRadar/StoredTopicRadarDiscoveryProvider.php`: hot-list and tracked-source evidence.
- `app/Services/TopicRadar/TopicRadarDiscoveryNormalizer.php`: shared result contract and stable identity.
- `app/Services/TopicRadar/TopicRadarScorer.php`: explainable score calculation.
- `app/Services/TopicRadar/TopicRadarClusterer.php`: deterministic clustering plus AI topic summaries.
- `app/Services/TopicRadar/TopicRadarKeywordService.php`: keyword suggestions and feedback weights.
- `app/Jobs/ScanTopicRadarRule.php`: asynchronous scan orchestration.
- `tests/Unit/TopicRadar/TopicRadarScorerTest.php`: scoring behavior.
- `tests/Unit/TopicRadar/TopicRadarDiscoveryNormalizerTest.php`: normalization and deduplication.

**Modify**

- `app/Models/TopicRadarRule.php`: new relationships and configuration casts.
- `app/Models/TopicRadarRun.php`: step relationship and progress helpers.
- `app/Services/TopicRadarService.php`: dashboard facade, task dispatch, legacy compatibility.
- `app/Http/Controllers/User/TopicRadarController.php`: asynchronous scan and run-status endpoints.
- `app/Console/Commands/ScanTopicRadar.php`: dispatch scheduled scans instead of synchronous local-only scans.
- `routes/web.php`: run status and failed-source retry routes.
- `routes/console.php`: retain daily scheduling with overlap protection.
- `resources/js/user/views/assets/TopicRadar.vue`: full external-loop workspace redesign.
- `tests/Feature/TopicRadarTest.php`: API, migration, active discovery, partial failure, feedback.
- `tests/js/topic-radar-ui.test.mjs`: required workspace states and responsive controls.

---

### Task 1: Add Evidence, Topic, Keyword, and Run-Step Data Models

**Files:**
- Create: `database/migrations/2026_08_09_000001_expand_topic_radar_external_loop.php`
- Create: `app/Models/TopicRadarDiscovery.php`
- Create: `app/Models/TopicRadarTopic.php`
- Create: `app/Models/TopicRadarKeyword.php`
- Create: `app/Models/TopicRadarRunStep.php`
- Modify: `app/Models/TopicRadarRule.php`
- Modify: `app/Models/TopicRadarRun.php`
- Test: `tests/Feature/TopicRadarTest.php`

**Interfaces:**
- Produces: `TopicRadarRule::keywords()`, `TopicRadarRule::topics()`, `TopicRadarRun::steps()`, `TopicRadarTopic::discoveries()`.
- Discovery uniqueness: `(user_id, source_platform, external_id)` when an external ID exists; otherwise `identity_hash`.

- [ ] **Step 1: Write the failing migration and relationship tests**

```php
it('stores one discovery as evidence for a semantic topic', function () {
    $user = User::factory()->create();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    $topic = TopicRadarTopic::query()->create([
        'user_id' => $user->id, 'topic_radar_rule_id' => $rule->id,
        'title' => '孩子如何勇敢拒绝陌生人', 'status' => 'pending',
        'total_score' => 72, 'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);
    $discovery = TopicRadarDiscovery::query()->create([
        'user_id' => $user->id, 'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'douyin', 'source_type' => 'keyword',
        'external_id' => 'aweme-1', 'identity_hash' => hash('sha256', 'douyin:aweme-1'),
        'title' => '孩子独自在家不要开门', 'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);
    $topic->discoveries()->attach($discovery->id, ['relevance_score' => 91, 'evidence_role' => 'original_hit']);

    expect($topic->discoveries)->toHaveCount(1)
        ->and($topic->discoveries->first()->pivot->evidence_role)->toBe('original_hit');
});
```

- [ ] **Step 2: Run the focused test and verify it fails because the new tables/models do not exist**

Run: `php artisan test tests/Feature/TopicRadarTest.php --filter="stores one discovery"`

- [ ] **Step 3: Implement additive tables, casts, fillable fields, indexes, and relationships**

Required columns include discovery source/identity/content/metrics/raw snapshot/status fields, topic summary/audience/pain/score/evidence counters/status fields, keyword source/status/weight/hit counters, and run-step status/count/error/cost fields. Add a non-destructive data migration that creates one topic and one discovery for every legacy candidate while retaining the original rows.

- [ ] **Step 4: Run migration tests and the existing radar suite**

Run: `php artisan test tests/Feature/TopicRadarTest.php`

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_08_09_000001_expand_topic_radar_external_loop.php app/Models/TopicRadar*.php tests/Feature/TopicRadarTest.php
git commit -m "Add topic radar evidence and topic models"
```

### Task 2: Normalize Active Platform Search Results

**Files:**
- Create: `app/Services/TopicRadar/TopicRadarDiscoveryProvider.php`
- Create: `app/Services/TopicRadar/TopicRadarDiscoveryNormalizer.php`
- Create: `app/Services/TopicRadar/TikHubTopicRadarDiscoveryProvider.php`
- Create: `tests/Unit/TopicRadar/TopicRadarDiscoveryNormalizerTest.php`
- Modify: `tests/Feature/TopicRadarTest.php`

**Interfaces:**
- `TopicRadarDiscoveryProvider::search(TopicRadarRule $rule, TopicRadarKeyword $keyword, string $platform): array`
- Normalized item keys: `platform`, `source_type`, `external_id`, `identity_hash`, `url`, `title`, `summary`, `author_name`, `author_external_id`, `cover_url`, `published_at`, `metrics`, `hashtags`, `suggested_keywords`, `raw`.

- [ ] **Step 1: Write failing normalization tests for Douyin, Xiaohongshu, and WeChat fixtures**

```php
it('builds the same normalized contract for all supported platforms', function (string $platform, array $payload) {
    $item = app(TopicRadarDiscoveryNormalizer::class)->normalize($platform, 'keyword', $payload);
    expect(array_keys($item))->toContain('platform', 'external_id', 'identity_hash', 'title', 'metrics', 'raw')
        ->and($item['platform'])->toBe($platform)
        ->and($item['identity_hash'])->not->toBeEmpty();
})->with('topic radar platform payloads');
```

- [ ] **Step 2: Run the unit test and verify the normalizer is missing**

Run: `php artisan test tests/Unit/TopicRadar/TopicRadarDiscoveryNormalizerTest.php`

- [ ] **Step 3: Implement the contract and TikHub endpoints**

Use:

- `GET /api/v1/xiaohongshu/app_v2/search_notes` with `keyword`, page 1, configured sort, and time filter.
- `POST /api/v1/douyin/search/fetch_video_search_v2` with cursor 0, sort type, publish window, and empty search ID.
- `POST /api/v1/wechat_search/v2/fetch_search` for keyword article discovery.

The provider must use backend tokens only, configured timeout/retry, redact upstream errors, and return `suggested_keywords` separately from discoveries.

- [ ] **Step 4: Add HTTP-faked feature tests proving keyword search works with zero content sources**

```php
Http::fake([
    '*search_notes*' => Http::response(xiaohongshuSearchFixture(), 200),
    '*fetch_video_search_v2*' => Http::response(douyinSearchFixture(), 200),
]);

$result = app(TikHubTopicRadarDiscoveryProvider::class)->search($rule, $keyword, 'douyin');
expect($result['discoveries'])->not->toBeEmpty();
```

- [ ] **Step 5: Run tests and commit**

Run: `php artisan test tests/Unit/TopicRadar/TopicRadarDiscoveryNormalizerTest.php tests/Feature/TopicRadarTest.php`

```bash
git add app/Services/TopicRadar tests/Unit/TopicRadar tests/Feature/TopicRadarTest.php
git commit -m "Add active topic discovery providers"
```

### Task 3: Add Stored Hot-List and Tracked-Account Sources

**Files:**
- Create: `app/Services/TopicRadar/StoredTopicRadarDiscoveryProvider.php`
- Modify: `app/Services/TopicRadarService.php`
- Test: `tests/Feature/TopicRadarTest.php`

**Interfaces:**
- `StoredTopicRadarDiscoveryProvider::hotLists(TopicRadarRule $rule): array`
- `StoredTopicRadarDiscoveryProvider::trackedSources(TopicRadarRule $rule): array`
- Both return the normalized discovery contract from Task 2.

- [ ] **Step 1: Write failing tests for hot-list snapshots and subscribed WeChat articles**

```php
it('finds hot lists and subscribed articles without treating them as required inputs', function () {
    seedTrendTopic('孩子不敢开口怎么办');
    seedWechatMaterial($user, '让孩子主动说英语的三个方法');

    $items = app(StoredTopicRadarDiscoveryProvider::class)->discover($rule);
    expect(collect($items)->pluck('source_type'))->toContain('hot_list', 'tracked_account');
});
```

- [ ] **Step 2: Run the test and verify the provider is missing**

Run: `php artisan test tests/Feature/TopicRadarTest.php --filter="finds hot lists"`

- [ ] **Step 3: Implement snapshot reads and due-source synchronization boundaries**

Read hot lists from `content_trend_topics`; read existing recent materials immediately. Only synchronize an enabled tracked source when its configured frequency is due. A tracked-source failure returns source diagnostics and never blocks keyword results.

- [ ] **Step 4: Run tests and commit**

```bash
php artisan test tests/Feature/TopicRadarTest.php
git add app/Services/TopicRadar/StoredTopicRadarDiscoveryProvider.php app/Services/TopicRadarService.php tests/Feature/TopicRadarTest.php
git commit -m "Combine stored radar evidence sources"
```

### Task 4: Implement Explainable Scoring, Clustering, and Keywords

**Files:**
- Create: `app/Services/TopicRadar/TopicRadarScorer.php`
- Create: `app/Services/TopicRadar/TopicRadarClusterer.php`
- Create: `app/Services/TopicRadar/TopicRadarKeywordService.php`
- Create: `tests/Unit/TopicRadar/TopicRadarScorerTest.php`
- Modify: `tests/Feature/TopicRadarTest.php`

**Interfaces:**
- `TopicRadarScorer::score(TopicRadarDiscovery $discovery, TopicRadarRule $rule): array{total: float, tier: string, components: array, reason: string}`
- `TopicRadarClusterer::cluster(TopicRadarRule $rule, Collection $discoveries): Collection<TopicRadarTopic>`
- `TopicRadarKeywordService::recordSuggestions(...)` and `applyFeedback(TopicRadarTopic $topic, string $status): void`.

- [ ] **Step 1: Write failing score tests**

```php
it('rewards relevant cross-platform rising small-account evidence', function () {
    $score = app(TopicRadarScorer::class)->score($discovery, $rule);
    expect($score['components'])->toHaveKeys([
        'relevance', 'freshness_growth', 'interaction', 'relative',
        'cross_platform', 'keyword_hits', 'data_quality',
    ])->and($score['total'])->toBeGreaterThan(70);
});
```

- [ ] **Step 2: Verify RED**

Run: `php artisan test tests/Unit/TopicRadar/TopicRadarScorerTest.php`

- [ ] **Step 3: Implement deterministic scoring and safe clustering fallback**

Implement the 25/15/15/15/10/10/10 weights from the design. First group exact normalized titles and high token-overlap titles deterministically. Send only shortlisted groups to the configured chat integration to produce JSON topic summaries; if AI fails, retain deterministic topics with a visible `analysis_pending` state and no chat charge.

- [ ] **Step 4: Add feedback tests**

Verify `adopted` and `worth_following` increase matched expanded-keyword weights, while `irrelevant` increments failure counters without altering seed keywords.

- [ ] **Step 5: Run tests and commit**

```bash
php artisan test tests/Unit/TopicRadar tests/Feature/TopicRadarTest.php
git add app/Services/TopicRadar tests/Unit/TopicRadar tests/Feature/TopicRadarTest.php
git commit -m "Score and cluster radar discoveries"
```

### Task 5: Run Scans Asynchronously with Recoverable Progress

**Files:**
- Create: `app/Jobs/ScanTopicRadarRule.php`
- Modify: `app/Services/TopicRadarService.php`
- Modify: `app/Http/Controllers/User/TopicRadarController.php`
- Modify: `app/Console/Commands/ScanTopicRadar.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/TopicRadarTest.php`

**Interfaces:**
- `TopicRadarService::dispatchScan(User $user, Collection $rules, string $trigger): TopicRadarRun`
- `GET /user/topic-radar/runs/{id}` returns run, steps, counts, costs, and sanitized errors.
- `POST /user/topic-radar/runs/{id}/retry` accepts `step_keys[]` and retries only failed sources.

- [ ] **Step 1: Write failing dispatch and progress tests with `Queue::fake()`**

```php
Queue::fake();
$response = $this->actingAs($user, 'web')->postJson('/user/topic-radar/scan');
$response->assertAccepted()->assertJsonPath('data.status', 'queued');
Queue::assertPushed(ScanTopicRadarRule::class);
```

- [ ] **Step 2: Verify RED**

Run: `php artisan test tests/Feature/TopicRadarTest.php --filter="queued"`

- [ ] **Step 3: Implement job steps and idempotency lock**

Create steps for Douyin, Xiaohongshu, WeChat search, hot lists, tracked accounts, normalization, clustering, and scoring. Use a per-user/per-rule cache lock. Each provider call records request count and cost metadata. Convert provider exceptions to sanitized step errors and complete the run as `partial` when at least one source succeeds.

- [ ] **Step 4: Add polling and failed-source retry tests**

Verify ownership, stable progress after refresh, duplicate scan rejection, partial completion, and retrying only failed steps.

- [ ] **Step 5: Update scheduler command and run tests**

Run: `php artisan test tests/Feature/TopicRadarTest.php`

- [ ] **Step 6: Commit**

```bash
git add app/Jobs/ScanTopicRadarRule.php app/Services/TopicRadarService.php app/Http/Controllers/User/TopicRadarController.php app/Console/Commands/ScanTopicRadar.php routes/web.php tests/Feature/TopicRadarTest.php
git commit -m "Run topic radar scans asynchronously"
```

### Task 6: Redesign the Topic Radar Workspace

**Files:**
- Modify: `resources/js/user/views/assets/TopicRadar.vue`
- Modify: `tests/js/topic-radar-ui.test.mjs`

**Interfaces:**
- Dashboard payload: `stats`, `rules`, `topics`, `active_run`, `source_health`, `estimated_calls`.
- Run payload: `status`, `progress`, `steps[]`, `request_count`, `cost`, `errors[]`.

- [ ] **Step 1: Write failing UI structure tests**

```js
test('renders external-loop sources and recoverable scan progress', () => {
  assert.match(page, /今日机会/);
  assert.match(page, /跨平台共振/);
  assert.match(page, /小账号爆款/);
  assert.match(page, /公众号长期选题/);
  assert.match(page, /来源健康度/);
  assert.match(page, /只重试失败来源/);
});
```

- [ ] **Step 2: Run and verify RED**

Run: `node --test tests/js/topic-radar-ui.test.mjs`

- [ ] **Step 3: Implement the full-width responsive workspace**

Use a compact header, 280px theme rail on large screens, flexible topic list, and right detail drawer. Add tabs for today, rising, cross-platform, small-account breakout, WeChat evergreen, pending, and adopted. Show source evidence, score breakdown, keyword origin, risk notice, and actions to add to topic pool/copywriting library. On screens below `lg`, collapse the theme rail and detail panel into drawers.

- [ ] **Step 4: Implement the three-step topic editor and run progress polling**

The editor steps are content direction, keywords/AI suggestions, and sources/frequency/call cap. Saving closes the drawer without scanning. Poll an active run every three seconds and stop polling at completed, partial, or failed.

- [ ] **Step 5: Run UI tests and production build**

```bash
node --test tests/js/topic-radar-ui.test.mjs
npm run build
```

- [ ] **Step 6: Commit**

```bash
git add resources/js/user/views/assets/TopicRadar.vue tests/js/topic-radar-ui.test.mjs
git commit -m "Redesign topic radar external loop workspace"
```

### Task 7: Migration, Billing Records, and End-to-End Verification

**Files:**
- Modify: `app/Services/TopicRadarService.php`
- Modify: `tests/Feature/TopicRadarTest.php`

**Interfaces:**
- Run cost records distinguish platform search, detail completion, transcription, and AI clustering.
- `TopicRadarService::dailyDigest(int $userId, CarbonInterface $date): array` is the future Hermes integration point.

- [ ] **Step 1: Write failing end-to-end tests**

Create a user with one “儿童英语绘本” rule, no tracked accounts, fake all three platform searches, run the job, and assert discoveries, one or more topics, run steps, request counts, and transaction records.

- [ ] **Step 2: Verify RED and implement billing metadata plus the digest query**

Run: `php artisan test tests/Feature/TopicRadarTest.php --filter="external loop"`

Use the existing `UserTransaction::TransactionType_ContentMaterial` for paid platform discovery and `UserTransaction::TransactionType_AiGateway` for AI clustering. Store `source=topic_radar`, `run_id`, `rule_id`, `step_key`, request count, model, and billing detail in transaction data. Implement `dailyDigest()` to return the five highest-scoring non-ignored topics first seen or updated on the requested local date.

- [ ] **Step 3: Verify legacy migration and no duplicate billing**

Run the same external IDs through a second scan. Assert evidence is updated, topic evidence is not duplicated, and detail/transcription charges are not repeated.

- [ ] **Step 4: Run complete verification**

```bash
php artisan migrate --pretend
php artisan test tests/Feature/TopicRadarTest.php tests/Unit/TopicRadar
node --test tests/js/topic-radar-ui.test.mjs
npm run build
php artisan route:list --path=user/topic-radar
git diff --check
```

- [ ] **Step 5: Inspect desktop and mobile screenshots**

Open `/user#/materials/topic-radar` at 1440x900, 1024x768, and 390x844. Verify no empty horizontal band, no nested cards, no text overlap, usable drawers, visible scan progress, and a clear empty state when no topics exist.

- [ ] **Step 6: Commit the integrated result**

```bash
git add app tests resources routes database docs
git commit -m "Complete topic radar external discovery loop"
```

## Final Acceptance

- A user with no benchmark accounts can create a topic and discover Douyin, Xiaohongshu, WeChat, and hot-list evidence.
- A platform outage yields a partial result with a retry action, not a blank page.
- Multiple evidence items become one explainable topic and do not pollute the material library.
- Accepted/irrelevant feedback changes expanded-keyword weights while preserving seed keywords.
- Scheduled scans append evidence and refresh topic heat without duplicate details or charges.
- The page uses the approved dense full-width UI on desktop and remains operable on mobile.
- The daily digest service can provide Top topics to Hermes without coupling Hermes deployment to this release.
