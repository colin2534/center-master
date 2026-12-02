<?php

use App\Jobs\ScanTopicRadarRule;
use App\Models\AiApiIntegration;
use App\Models\ContentMaterial;
use App\Models\ContentSource;
use App\Models\ContentTrendEntry;
use App\Models\ContentTrendSnapshot;
use App\Models\ContentTrendTopic;
use App\Models\TopicRadarDiscovery;
use App\Models\TopicRadarKeyword;
use App\Models\TopicRadarRule;
use App\Models\TopicRadarRun;
use App\Models\TopicRadarTopic;
use App\Models\User;
use App\Models\UserTransaction;
use App\Services\ContentSources\MooreWechatContentSourceService;
use App\Services\TopicRadar\StoredTopicRadarDiscoveryProvider;
use App\Services\TopicRadar\TikHubTopicRadarDiscoveryProvider;
use App\Services\TopicRadar\TopicRadarClusterer;
use App\Services\TopicRadar\TopicRadarKeywordService;
use App\Services\TopicRadarService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('shows raw discovered works even when the score is zero', function () {
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    TopicRadarDiscovery::query()->create([
        'user_id' => $user->id, 'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'douyin', 'source_type' => 'keyword',
        'identity_hash' => hash('sha256', 'unfiltered-work'), 'title' => 'A different but useful story',
        'source_url' => 'https://example.com/work', 'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);
    $this->actingAs($user, 'web')->getJson('/user/topic-radar')
        ->assertOk()->assertJsonPath('data.discoveries.0.title', 'A different but useful story');
});

it('scopes the same discovery identity to each monitor rule', function () {
    $user = topicRadarUser();
    $firstRule = TopicRadarRule::query()->create(radarRuleData($user));
    $secondRule = TopicRadarRule::query()->create([
        ...radarRuleData($user),
        'name' => 'Shenzhen household registration',
        'keywords' => ['深圳户口'],
    ]);
    $identity = hash('sha256', 'shared-platform-item');

    foreach ([$firstRule, $secondRule] as $rule) {
        TopicRadarDiscovery::query()->create([
            'user_id' => $user->id,
            'topic_radar_rule_id' => $rule->id,
            'source_platform' => 'douyin',
            'source_type' => 'keyword',
            'external_id' => 'shared-platform-item',
            'identity_hash' => $identity,
            'title' => 'Shared source item',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);
    }

    expect(TopicRadarDiscovery::query()->where('identity_hash', $identity)->count())->toBe(2)
        ->and(TopicRadarDiscovery::query()->where('topic_radar_rule_id', $firstRule->id)->count())->toBe(1)
        ->and(TopicRadarDiscovery::query()->where('topic_radar_rule_id', $secondRule->id)->count())->toBe(1);
});

function topicRadarUser(string $phone = '13800138111'): User
{
    return User::query()->create([
        'phone' => $phone,
        'nick_name' => 'Topic Radar User',
    ]);
}

function radarRuleData(User $user): array
{
    return [
        'user_id' => $user->id,
        'name' => 'Parenting topics',
        'keywords' => ['children'],
    ];
}

function seedTrendTopic(string $title): ContentTrendTopic
{
    $topic = ContentTrendTopic::query()->create([
        'canonical_key' => 'trend:'.md5($title),
        'title' => $title,
        'first_seen_at' => now(),
        'last_seen_at' => now(),
        'appearance_count' => 1,
        'platform_count' => 1,
        'best_rank' => 3,
    ]);
    $snapshot = ContentTrendSnapshot::query()->create([
        'provider' => 'test',
        'source_key' => 'test:'.md5($title),
        'source_title' => 'Test hot list',
        'platform' => 'wechat',
        'list_type' => 'hot',
        'status' => 'completed',
        'item_count' => 1,
        'captured_at' => now(),
    ]);
    ContentTrendEntry::query()->create([
        'content_trend_snapshot_id' => $snapshot->id,
        'content_trend_topic_id' => $topic->id,
        'platform' => 'wechat',
        'list_type' => 'hot',
        'external_id' => 'hot-'.$topic->id,
        'title' => $title,
        'rank' => 3,
        'heat_value' => 98765,
        'captured_at' => now(),
    ]);

    return $topic;
}

function seedWechatMaterial(User $user, ContentSource $source, string $title, string $status = 'library'): ContentMaterial
{
    return ContentMaterial::query()->create([
        'user_id' => $user->id,
        'content_source_id' => $source->id,
        'source_platform' => 'wechat',
        'source_method' => 'benchmark_account',
        'external_id' => 'article-'.md5($title),
        'source_url' => 'https://mp.weixin.qq.com/s/'.md5($title),
        'content_type' => 'image_text',
        'status' => $status,
        'title' => $title,
        'original_text' => 'Article body for '.$title,
        'author_name' => $source->name,
        'author_external_id' => $source->external_id,
        'metrics' => ['reads' => 1200],
        'published_at' => now(),
        'first_collected_at' => now(),
    ]);
}

it('queues a scan without charging for rule creation or edits', function () {
    Queue::fake();
    $user = topicRadarUser();

    $ruleId = $this->actingAs($user, 'web')->postJson('/user/topic-radar/rules', [
        'name' => 'Queued parenting scan',
        'keywords' => ['parenting'],
        'platforms' => ['douyin'],
    ])->assertOk()->json('data.id');
    $this->actingAs($user, 'web')->putJson('/user/topic-radar/rules/'.$ruleId, [
        'keywords' => ['parenting', 'boundaries'],
    ])->assertOk();
    Queue::assertNothingPushed();

    $response = $this->actingAs($user, 'web')->postJson('/user/topic-radar/scan', [
        'rule_id' => $ruleId,
    ]);

    $response->assertAccepted()
        ->assertJsonPath('data.status', 'queued')
        ->assertJsonPath('data.rule_id', $ruleId);
    expect($response->json('data.id'))->toBeInt();
    Queue::assertPushed(ScanTopicRadarRule::class, 1);
});

it('returns owned queued progress and rejects a duplicate scan', function () {
    Queue::fake();
    $user = topicRadarUser();
    $other = topicRadarUser('13800138112');
    $rule = TopicRadarRule::query()->create(radarRuleData($user));

    $runId = $this->actingAs($user, 'web')->postJson('/user/topic-radar/scan', [
        'rule_id' => $rule->id,
    ])->assertAccepted()->json('data.id');

    $this->actingAs($user, 'web')->getJson('/user/topic-radar/runs/'.$runId)
        ->assertOk()
        ->assertJsonPath('data.status', 'queued')
        ->assertJsonPath('data.counts.total_steps', 8)
        ->assertJsonPath('data.costs.total', 0)
        ->assertJsonCount(8, 'data.steps');
    $this->actingAs($other, 'web')->getJson('/user/topic-radar/runs/'.$runId)->assertNotFound();
    $this->actingAs($user, 'web')->postJson('/user/topic-radar/scan', [
        'rule_id' => $rule->id,
    ])->assertConflict();
    Queue::assertPushed(ScanTopicRadarRule::class, 1);
});

it('keeps successful sources when one fails and retries only that failed source', function () {
    Queue::fake();
    $provider = new class extends TikHubTopicRadarDiscoveryProvider
    {
        public array $calls = [];

        public bool $failDouyin = true;

        public function __construct() {}

        public function search(TopicRadarRule $rule, TopicRadarKeyword $keyword, string $platform): array
        {
            $this->calls[] = $platform;
            if ($platform === 'douyin' && $this->failDouyin) {
                throw new RuntimeException('secret upstream token should not leak');
            }

            return [
                'discoveries' => [[
                    'platform' => $platform,
                    'source_type' => 'keyword',
                    'external_id' => $platform.'-result',
                    'identity_hash' => hash('sha256', $platform.':result'),
                    'url' => 'https://example.test/'.$platform.'/result',
                    'title' => 'Children parenting boundaries on '.$platform,
                    'summary' => 'Practical parenting boundaries for children',
                    'author_name' => 'Test author',
                    'author_external_id' => 'author-1',
                    'cover_url' => null,
                    'published_at' => now()->toDateTimeString(),
                    'metrics' => ['likes' => 500, 'comments' => 20],
                    'hashtags' => ['parenting'],
                    'suggested_keywords' => ['family boundaries'],
                    'raw' => ['id' => $platform.'-result'],
                ]],
                'suggested_keywords' => ['family boundaries'],
            ];
        }
    };
    app()->instance(TikHubTopicRadarDiscoveryProvider::class, $provider);
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user) + [
        'platforms' => ['douyin', 'xiaohongshu', 'wechat'],
    ]);

    $runId = $this->actingAs($user, 'web')->postJson('/user/topic-radar/scan', [
        'rule_id' => $rule->id,
    ])->assertAccepted()->json('data.id');
    Queue::pushed(ScanTopicRadarRule::class)->sole()->handle(app(TopicRadarService::class));

    $progress = $this->actingAs($user, 'web')->getJson('/user/topic-radar/runs/'.$runId)
        ->assertOk()
        ->assertJsonPath('data.status', 'partial_success')
        ->assertJsonPath('data.counts.failed_steps', 1)
        ->assertJsonPath('data.counts.scanned', 2)
        ->assertJsonMissing(['secret upstream token should not leak']);
    expect(collect($progress->json('data.steps'))->firstWhere('step_key', 'source_douyin')['status'])->toBe('failed')
        ->and(TopicRadarDiscovery::query()->where('topic_radar_rule_id', $rule->id)->count())->toBe(2);

    $provider->failDouyin = false;
    $provider->calls = [];
    Queue::fake();
    $this->actingAs($user, 'web')->postJson('/user/topic-radar/runs/'.$runId.'/retry', [
        'step_keys' => ['source_douyin'],
    ])->assertAccepted()->assertJsonPath('data.status', 'queued');
    $retryJob = Queue::pushed(ScanTopicRadarRule::class)->sole();
    expect($retryJob->stepKeys)->toBe(['source_douyin']);
    $retryJob->handle(app(TopicRadarService::class));

    $this->actingAs($user, 'web')->getJson('/user/topic-radar/runs/'.$runId)
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.counts.failed_steps', 0)
        ->assertJsonPath('data.counts.scanned', 3);
    expect(collect($provider->calls)->unique()->values()->all())->toBe(['douyin'])
        ->and(TopicRadarDiscovery::query()->where('topic_radar_rule_id', $rule->id)->count())->toBe(3)
        ->and(TopicRadarRun::query()->findOrFail($runId)->finished_at)->not->toBeNull();
});

it('finds hot lists and approved subscribed articles without treating them as required inputs', function () {
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    $source = ContentSource::query()->create([
        'user_id' => $user->id,
        'platform' => 'wechat',
        'source_type' => 'account',
        'name' => 'Parenting account',
        'external_id' => 'wx-parenting',
        'sync_frequency' => 'manual',
    ]);
    seedTrendTopic('Children do not dare to speak up');
    seedWechatMaterial($user, $source, 'Three ways to encourage children to speak English');
    seedWechatMaterial($user, $source, 'Unreviewed article', 'inbox');

    $result = app(StoredTopicRadarDiscoveryProvider::class)->discover($rule);

    expect(collect($result['discoveries'])->pluck('source_type'))
        ->toContain('hot_list', 'tracked_account')
        ->and(collect($result['discoveries'])->pluck('title'))->not->toContain('Unreviewed article')
        ->and($result['diagnostics'])->toBe([]);
});

it('excludes entries from incomplete and failed hot-list snapshots', function () {
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    seedTrendTopic('Completed hot topic');
    seedTrendTopic('Incomplete hot topic');
    seedTrendTopic('Failed hot topic');
    ContentTrendSnapshot::query()->where('source_key', 'test:'.md5('Incomplete hot topic'))->update(['status' => 'running']);
    ContentTrendSnapshot::query()->where('source_key', 'test:'.md5('Failed hot topic'))->update(['status' => 'failed']);

    $items = app(StoredTopicRadarDiscoveryProvider::class)->hotLists($rule);

    expect(collect($items)->pluck('title'))
        ->toContain('Completed hot topic')
        ->not->toContain('Incomplete hot topic', 'Failed hot topic');
});

it('preserves standardized metrics from approved tracked materials', function () {
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    $source = ContentSource::query()->create([
        'user_id' => $user->id,
        'platform' => 'wechat',
        'source_type' => 'account',
        'name' => 'Metrics account',
        'external_id' => 'wx-metrics',
        'sync_frequency' => 'manual',
    ]);
    $material = seedWechatMaterial($user, $source, 'Metrics article');
    $material->update(['metrics' => ['reads' => 1200, 'likes' => 36, 'comments' => 4]]);

    $items = app(StoredTopicRadarDiscoveryProvider::class)->trackedSources($rule);

    expect($items)->toHaveCount(1)
        ->and($items[0]['metrics'])->toBe(['reads' => 1200, 'likes' => 36, 'comments' => 4]);
});

it('keeps stored evidence when a due tracked source cannot synchronize', function () {
    app()->instance(MooreWechatContentSourceService::class, new class extends MooreWechatContentSourceService
    {
        public function sync(ContentSource $source, int $limit = 12): array
        {
            throw new RuntimeException('collector unavailable');
        }
    });
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    $source = ContentSource::query()->create([
        'user_id' => $user->id,
        'platform' => 'wechat',
        'source_type' => 'account',
        'name' => 'Due account',
        'external_id' => 'wx-due',
        'sync_frequency' => 'daily',
        'last_synced_at' => now()->subDays(2),
    ]);
    seedTrendTopic('Children need confidence');
    seedWechatMaterial($user, $source, 'Existing approved article');

    $result = app(StoredTopicRadarDiscoveryProvider::class)->discover($rule);

    expect(collect($result['discoveries'])->pluck('source_type'))
        ->toContain('hot_list', 'tracked_account')
        ->and($result['diagnostics'])->toBe([[
            'source' => 'tracked_account',
            'content_source_id' => $source->id,
            'message' => 'collector unavailable',
        ]]);
});

it('does not synchronize a tracked source before its configured frequency is due', function () {
    $syncService = new class extends MooreWechatContentSourceService
    {
        public int $calls = 0;

        public function sync(ContentSource $source, int $limit = 12): array
        {
            $this->calls++;

            return [];
        }
    };
    app()->instance(MooreWechatContentSourceService::class, $syncService);
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    $source = ContentSource::query()->create([
        'user_id' => $user->id,
        'platform' => 'wechat',
        'source_type' => 'account',
        'name' => 'Fresh account',
        'external_id' => 'wx-fresh',
        'sync_frequency' => 'daily',
        'last_synced_at' => now()->subHours(2),
    ]);
    seedWechatMaterial($user, $source, 'Fresh approved article');

    $result = app(StoredTopicRadarDiscoveryProvider::class)->discover($rule);

    expect($syncService->calls)->toBe(0)
        ->and(collect($result['discoveries'])->pluck('source_type'))->toContain('tracked_account')
        ->and($result['diagnostics'])->toBe([]);
});

it('searches every supported platform by keyword without any benchmark account', function () {
    config()->set('services.tikhub.api_key', 'server-only-test-token');
    config()->set('services.tikhub.base_url', 'https://example.test');
    Http::fake([
        'example.test/api/v1/xiaohongshu/app_v2/search_notes*' => Http::response([
            'code' => 200,
            'data' => ['data' => ['notes' => [[
                'note_id' => 'xhs-search-1',
                'display_title' => 'XHS keyword result',
                'desc' => 'A note found by a keyword search',
                'tag_list' => ['new keyword'],
            ]]]],
        ]),
        'example.test/api/v1/douyin/search/fetch_video_search_v2' => Http::response([
            'code' => 200,
            'data' => ['business_data' => [[
                'data' => ['aweme_info' => [
                    'aweme_id' => 'dy-search-1',
                    'desc' => 'Douyin keyword result',
                    'cha_list' => [['cha_name' => 'new keyword']],
                ]],
            ]]],
        ]),
        'example.test/api/v1/wechat_search/v2/fetch_search' => Http::response([
            'code' => 200,
            'data' => ['data' => ['items' => [[
                'appmsgid' => 'wx-search-1',
                'itemidx' => 1,
                'title' => 'WeChat keyword result',
                'digest' => 'An article found by a keyword search',
                'keywords' => ['new keyword'],
            ]]]],
        ]),
    ]);
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user) + ['lookback_days' => 7]);
    $keyword = TopicRadarKeyword::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'keyword' => 'parenting',
    ]);

    expect(ContentSource::query()->where('user_id', $user->id)->count())->toBe(0);

    foreach (['douyin', 'xiaohongshu', 'wechat'] as $platform) {
        $result = app(TikHubTopicRadarDiscoveryProvider::class)->search($rule, $keyword, $platform);

        expect($result['discoveries'])->toHaveCount(1)
            ->and($result['discoveries'][0]['platform'])->toBe($platform)
            ->and($result['suggested_keywords'])->toBe(['new keyword']);
    }

    Http::assertSentCount(3);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer server-only-test-token'));
    Http::assertSent(fn ($request) => $request->url() === 'https://example.test/api/v1/xiaohongshu/app_v2/search_notes?keyword=parenting&page=1&sort_type=general&note_type=%E4%B8%8D%E9%99%90&time_filter=%E4%B8%8D%E9%99%90'
        && $request->method() === 'GET');
    Http::assertSent(fn ($request) => $request->url() === 'https://example.test/api/v1/douyin/search/fetch_video_search_v2'
        && $request['cursor'] === 0
        && $request['sort_type'] === '0'
        && $request['publish_time'] === '7'
        && $request['filter_duration'] === '0'
        && $request['content_type'] === '0'
        && $request['search_id'] === ''
        && $request['backtrace'] === '');
    Http::assertSent(fn ($request) => $request->url() === 'https://example.test/api/v1/wechat_search/v2/fetch_search'
        && $request['business_type'] === 'article'
        && $request['offset'] === 0
        && $request['cursor'] === '');
});

it('redacts upstream keyword search errors', function () {
    config()->set('services.tikhub.api_key', 'server-only-test-token');
    config()->set('services.tikhub.base_url', 'https://example.test');
    config()->set('topic_radar.discovery.request_retries', 1);
    Http::fake([
        '*' => Http::response(['code' => 500, 'message' => 'raw upstream failure token=leak'], 500),
    ]);
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    $keyword = TopicRadarKeyword::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'keyword' => 'parenting',
    ]);

    expect(fn () => app(TikHubTopicRadarDiscoveryProvider::class)->search($rule, $keyword, 'douyin'))
        ->toThrow(RuntimeException::class, 'Topic discovery search is temporarily unavailable.');

    Http::assertSentCount(2);
});

it('stores one discovery as evidence for a semantic topic', function () {
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    $topic = TopicRadarTopic::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'title' => 'Helping children set boundaries',
        'status' => 'pending',
        'total_score' => 72,
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);
    $discovery = TopicRadarDiscovery::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'douyin',
        'source_type' => 'keyword',
        'external_id' => 'aweme-1',
        'identity_hash' => hash('sha256', 'douyin:aweme-1'),
        'title' => 'Children should not open the door alone',
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);
    $topic->discoveries()->attach($discovery->id, [
        'relevance_score' => 91,
        'evidence_role' => 'original_hit',
    ]);

    expect($topic->discoveries)->toHaveCount(1)
        ->and($topic->discoveries->first()->pivot->evidence_role)->toBe('original_hit');
});

it('enforces canonical topic uniqueness for scoped and unscoped rules', function () {
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    $base = [
        'user_id' => $user->id,
        'title' => 'Canonical topic',
        'canonical_key' => 'canonical-topic-key',
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ];

    TopicRadarTopic::query()->create($base + ['topic_radar_rule_id' => $rule->id]);
    expect(fn () => TopicRadarTopic::query()->create($base + ['topic_radar_rule_id' => $rule->id]))
        ->toThrow(QueryException::class);

    TopicRadarTopic::query()->create($base + [
        'topic_radar_rule_id' => null,
        'canonical_key' => 'unscoped-topic-key',
    ]);
    expect(fn () => TopicRadarTopic::query()->create($base + [
        'topic_radar_rule_id' => null,
        'canonical_key' => 'unscoped-topic-key',
    ]))->toThrow(QueryException::class);
});

it('creates a monitor rule and returns it only to its owner', function () {
    $user = topicRadarUser();
    $other = topicRadarUser('13800138112');

    $this->actingAs($user, 'web')->postJson('/user/topic-radar/rules', [
        'name' => '儿童英语绘本',
        'keywords' => ['英语绘本', '儿童情绪'],
        'excluded_keywords' => ['成人'],
        'platforms' => ['douyin', 'xiaohongshu'],
        'lookback_days' => 14,
    ])->assertOk()
        ->assertJsonPath('data.name', '儿童英语绘本')
        ->assertJsonPath('data.keywords.0', '英语绘本');

    $this->actingAs($other, 'web')->getJson('/user/topic-radar')
        ->assertOk()
        ->assertJsonCount(0, 'data.rules');
});

it('finds abnormal benchmark posts and stores explainable scores', function () {
    $user = topicRadarUser();
    $source = ContentSource::query()->create([
        'user_id' => $user->id,
        'platform' => 'douyin',
        'source_type' => 'account',
        'name' => '英语绘本对标号',
        'external_id' => 'benchmark-1',
    ]);

    foreach ([100, 110, 90, 105, 95] as $index => $likes) {
        ContentMaterial::query()->create([
            'user_id' => $user->id,
            'content_source_id' => $source->id,
            'source_platform' => 'douyin',
            'source_method' => 'benchmark',
            'external_id' => 'normal-'.$index,
            'title' => '普通英语绘本 '.$index,
            'metrics' => ['likes' => $likes, 'comments' => 5, 'shares' => 2],
            'published_at' => now()->subDays($index + 1),
        ]);
    }

    $hit = ContentMaterial::query()->create([
        'user_id' => $user->id,
        'content_source_id' => $source->id,
        'source_platform' => 'douyin',
        'source_method' => 'benchmark',
        'external_id' => 'hit-1',
        'title' => '小狐狸学会勇敢说不的英语绘本',
        'metrics' => ['likes' => 900, 'comments' => 80, 'shares' => 60],
        'published_at' => now()->subHour(),
    ]);

    $ruleId = $this->actingAs($user, 'web')->postJson('/user/topic-radar/rules', [
        'name' => '儿童英语绘本',
        'keywords' => ['英语绘本', '小狐狸'],
        'platforms' => ['douyin'],
        'lookback_days' => 30,
    ])->json('data.id');

    $result = app(TopicRadarService::class)->scan(TopicRadarRule::query()->findOrFail($ruleId));
    expect($result['selected'])->toBe(6);

    $response = $this->actingAs($user, 'web')->getJson('/user/topic-radar?status=pending');
    $response->assertOk();

    $candidate = collect($response->json('data.candidates'))->firstWhere('content_material_id', $hit->id);
    expect($candidate)->not->toBeNull()
        ->and($candidate['relative_ratio'])->toBeGreaterThanOrEqual(4)
        ->and($candidate['total_score'])->toBeGreaterThanOrEqual(70)
        ->and($candidate['evidence']['keyword_hits'])->toContain('英语绘本')
        ->and($candidate['recommendation_reason'])->not->toBeEmpty();
});

it('persists human feedback on a candidate', function () {
    $user = topicRadarUser();

    $ruleId = $this->actingAs($user, 'web')->postJson('/user/topic-radar/rules', [
        'name' => '家长教育焦虑',
        'keywords' => ['教育焦虑'],
        'platforms' => ['douyin'],
    ])->json('data.id');

    ContentMaterial::query()->create([
        'user_id' => $user->id,
        'source_platform' => 'douyin',
        'external_id' => 'manual-1',
        'title' => '如何缓解家长教育焦虑',
        'metrics' => ['likes' => 1200, 'comments' => 120, 'shares' => 30],
        'published_at' => now(),
    ]);

    $result = app(TopicRadarService::class)->scan(TopicRadarRule::query()->findOrFail($ruleId));
    $candidateId = data_get($result, 'candidates.0.id');

    $this->actingAs($user, 'web')->putJson('/user/topic-radar/candidates/'.$candidateId.'/status', [
        'status' => 'adopted',
        'feedback_note' => '改编成家长口播视频',
    ])->assertOk()
        ->assertJsonPath('data.status', 'adopted');

    $this->assertDatabaseHas('topic_radar_candidates', [
        'id' => $candidateId,
        'user_id' => $user->id,
        'status' => 'adopted',
        'feedback_note' => '改编成家长口播视频',
    ]);
    $this->assertDatabaseHas('topic_radar_feedback', [
        'topic_radar_candidate_id' => $candidateId,
        'user_id' => $user->id,
        'from_status' => 'pending',
        'to_status' => 'adopted',
    ]);
});

it('versions rule changes and preserves the scan configuration', function () {
    $user = topicRadarUser();
    $ruleId = $this->actingAs($user, 'web')->postJson('/user/topic-radar/rules', [
        'name' => '绘本选题',
        'keywords' => ['绘本'],
        'platforms' => ['douyin'],
    ])->json('data.id');

    $this->actingAs($user, 'web')->putJson('/user/topic-radar/rules/'.$ruleId, [
        'keywords' => ['绘本', '情绪教育'],
    ])->assertOk()->assertJsonPath('data.version', 2);

    app(TopicRadarService::class)->scan(TopicRadarRule::query()->findOrFail($ruleId));

    $this->assertDatabaseHas('topic_radar_runs', [
        'topic_radar_rule_id' => $ruleId,
        'scoring_version' => 'v1',
    ]);
    $snapshot = json_decode((string) DB::table('topic_radar_runs')->where('topic_radar_rule_id', $ruleId)->value('config_snapshot'), true);
    expect($snapshot['version'])->toBe(2)
        ->and($snapshot['keywords'])->toContain('情绪教育');
});

it('includes older posts that were newly collected into the workspace', function () {
    $user = topicRadarUser();
    ContentMaterial::query()->create([
        'user_id' => $user->id,
        'source_platform' => 'douyin',
        'external_id' => 'old-but-newly-collected',
        'title' => '儿童英语绘本故事',
        'metrics' => ['likes' => 300, 'comments' => 20],
        'published_at' => now()->subMonths(6),
        'first_collected_at' => now(),
    ]);

    $ruleId = $this->actingAs($user, 'web')->postJson('/user/topic-radar/rules', [
        'name' => '儿童英语绘本',
        'keywords' => ['英语绘本'],
        'platforms' => ['douyin'],
        'lookback_days' => 14,
    ])->json('data.id');

    $result = app(TopicRadarService::class)->scan(TopicRadarRule::query()->findOrFail($ruleId));
    expect($result['selected'])->toBe(1)
        ->and(data_get($result, 'diagnostics.materials_keyword_matched'))->toBe(1)
        ->and(data_get($result, 'diagnostics.materials_selected'))->toBe(1);
});

it('backfills a stable legacy-candidate snapshot and preserves legacy rows after rollback', function () {
    $migration = require database_path('migrations/2026_08_09_000001_expand_topic_radar_external_loop.php');
    $migration->down();

    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    $now = now();
    $initialCandidates = collect(range(1, 1001))->map(function (int $index) use ($user, $rule, $now): array {
        return [
            'user_id' => $user->id,
            'topic_radar_rule_id' => $rule->id,
            'candidate_key' => 'legacy-'.$index,
            'source_type' => 'keyword',
            'source_platform' => 'douyin',
            'title' => $index === 1 ? 'Legacy topic' : 'Legacy topic '.$index,
            'summary' => $index === 1 ? 'Legacy summary' : null,
            'total_score' => $index === 1 ? 88.5 : 50,
            'scores' => $index === 1 ? json_encode(['keyword_fit' => 25]) : null,
            'evidence' => $index === 1 ? json_encode(['keyword_hits' => ['children']]) : null,
            'status' => 'pending',
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    });
    DB::table('topic_radar_candidates')->insert($initialCandidates->all());

    $firstCandidateId = (int) DB::table('topic_radar_candidates')->min('id');
    $deletedCandidateId = (int) DB::table('topic_radar_candidates')->orderBy('id')->skip(1)->value('id');
    $lastCandidateId = (int) DB::table('topic_radar_candidates')->max('id');
    $lateCandidateId = null;
    $mutated = false;

    DB::listen(function ($query) use (&$mutated, &$lateCandidateId, $deletedCandidateId, $user, $rule, $now): void {
        if ($mutated || ! str_contains($query->sql, 'from "topic_radar_candidates"')) {
            return;
        }

        $mutated = true;
        DB::table('topic_radar_candidates')->where('id', $deletedCandidateId)->delete();
        $lateCandidateId = DB::table('topic_radar_candidates')->insertGetId([
            'user_id' => $user->id,
            'topic_radar_rule_id' => $rule->id,
            'candidate_key' => 'legacy-late',
            'source_type' => 'keyword',
            'source_platform' => 'douyin',
            'title' => 'Late legacy topic',
            'total_score' => 50,
            'status' => 'pending',
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    });

    $migration->up();

    $topic = DB::table('topic_radar_topics')
        ->where('canonical_key', 'legacy-candidate:'.$firstCandidateId)
        ->first();
    $discovery = DB::table('topic_radar_discoveries')
        ->where('identity_hash', hash('sha256', 'legacy:candidate:'.$firstCandidateId))
        ->first();

    expect($mutated)->toBeTrue()
        ->and(DB::table('topic_radar_topics')->count())->toBe(1000)
        ->and(DB::table('topic_radar_discoveries')->count())->toBe(1000)
        ->and(DB::table('topic_radar_discovery_topic')->count())->toBe(1000)
        ->and(DB::table('topic_radar_topics')->where('canonical_key', 'legacy-candidate:'.$lastCandidateId)->exists())->toBeTrue()
        ->and(DB::table('topic_radar_topics')->where('canonical_key', 'legacy-candidate:'.$lateCandidateId)->exists())->toBeFalse()
        ->and(json_decode($topic->scores, true))->toBe(['keyword_fit' => 25])
        ->and(json_decode($discovery->raw_snapshot, true))->toBe(['keyword_hits' => ['children']])
        ->and(DB::table('topic_radar_discovery_topic')
            ->where('topic_radar_topic_id', $topic->id)
            ->where('topic_radar_discovery_id', $discovery->id)
            ->where('evidence_role', 'legacy_candidate')
            ->exists())->toBeTrue();

    $duplicateExternalId = [
        'user_id' => $user->id,
        'source_platform' => 'douyin',
        'source_type' => 'keyword',
        'external_id' => 'same-external-id',
        'identity_hash' => hash('sha256', 'external:first'),
        'title' => 'First duplicate check',
        'first_seen_at' => $now,
        'last_seen_at' => $now,
    ];
    TopicRadarDiscovery::query()->create($duplicateExternalId);
    expect(fn () => TopicRadarDiscovery::query()->create([
        ...$duplicateExternalId,
        'identity_hash' => hash('sha256', 'external:second'),
    ]))->toThrow(QueryException::class);

    $identityOnly = [
        'user_id' => $user->id,
        'source_platform' => 'douyin',
        'source_type' => 'keyword',
        'external_id' => null,
        'identity_hash' => hash('sha256', 'identity-only'),
        'title' => 'Identity-only duplicate check',
        'first_seen_at' => $now,
        'last_seen_at' => $now,
    ];
    TopicRadarDiscovery::query()->create($identityOnly);
    expect(fn () => TopicRadarDiscovery::query()->create($identityOnly))->toThrow(QueryException::class);

    $migration->down();

    expect(Schema::hasTable('topic_radar_candidates'))->toBeTrue()
        ->and(DB::table('topic_radar_candidates')->where('id', $lastCandidateId)->exists())->toBeTrue();
});

it('clusters normalized and high-overlap titles before analyzing only shortlisted groups', function () {
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user) + [
        'keywords' => ['children', 'English'],
        'minimum_interactions' => 100,
        'lookback_days' => 7,
    ]);
    AiApiIntegration::query()->where('category', AiApiIntegration::CATEGORY_CHAT)->delete();
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT,
        'name' => 'Topic test chat',
        'provider' => 'test',
        'base_url' => 'https://chat.example.test/v1',
        'api_key' => 'chat-test-key',
        'model' => 'topic-test-model',
        'endpoint_path' => '/chat/completions',
        'enabled' => true,
        'is_default' => true,
    ]);
    Http::fake([
        'chat.example.test/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => json_encode([
                'title' => 'Confident English at home',
                'summary' => 'A repeatable home speaking routine.',
                'audience' => ['parents of young learners'],
                'pain_points' => ['children avoid speaking'],
                'keywords' => ['children', 'English', 'confidence'],
            ])]]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50],
        ]),
    ]);

    $discoveries = collect([
        ['douyin', 'dy-1', 'Help children speak English with confidence', 1200],
        ['xiaohongshu', 'xhs-1', 'Help children speak English with confidence!', 950],
        ['wechat', 'wx-1', 'Children speak English with confidence at home', 800],
        ['wechat', 'wx-low', 'Remote work tax guide', 0],
    ])->map(function (array $item) use ($user, $rule) {
        return TopicRadarDiscovery::query()->create([
            'user_id' => $user->id,
            'topic_radar_rule_id' => $rule->id,
            'source_platform' => $item[0],
            'source_type' => 'keyword',
            'external_id' => $item[1],
            'identity_hash' => hash('sha256', $item[0].':'.$item[1]),
            'title' => $item[2],
            'summary' => $item[2],
            'source_url' => 'https://example.test/'.$item[1],
            'author_name' => 'Author '.$item[1],
            'metrics' => $item[3] > 0 ? [
                'likes' => $item[3],
                'comments' => 80,
                'shares' => 30,
                'growth_rate' => 120,
                'relative_ratio' => 8,
                'platform_count' => 3,
            ] : [],
            'published_at' => $item[3] > 0 ? now()->subHours(4) : now()->subDays(30),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);
    });

    $topics = app(TopicRadarClusterer::class)->cluster($rule, $discoveries);

    expect($topics)->toHaveCount(2)
        ->and($topics->firstWhere('title', 'Confident English at home'))->not->toBeNull()
        ->and($topics->firstWhere('title', 'Confident English at home')->discovery_count)->toBe(3)
        ->and($topics->firstWhere('title', 'Remote work tax guide')->discovery_count)->toBe(1)
        ->and($topics->firstWhere('title', 'Remote work tax guide')->status)->toBe('pending');
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['model'] === 'topic-test-model'
        && count(json_decode($request['messages'][1]['content'], true)['evidence']) === 3);
});

it('retains deterministic topics as analysis pending without a chat charge when AI fails', function () {
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user) + [
        'minimum_interactions' => 10,
        'lookback_days' => 7,
    ]);
    AiApiIntegration::query()->where('category', AiApiIntegration::CATEGORY_CHAT)->delete();
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT,
        'name' => 'Failing topic chat',
        'provider' => 'test',
        'base_url' => 'https://chat.example.test/v1',
        'api_key' => 'chat-test-key',
        'model' => 'topic-test-model',
        'endpoint_path' => '/chat/completions',
        'enabled' => true,
        'is_default' => true,
    ]);
    Http::fake([
        'chat.example.test/v1/chat/completions' => Http::response(['error' => 'upstream detail'], 500),
    ]);
    $discovery = TopicRadarDiscovery::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'douyin',
        'source_type' => 'keyword',
        'external_id' => 'dy-ai-failure',
        'identity_hash' => hash('sha256', 'douyin:dy-ai-failure'),
        'title' => 'Children reading confidence',
        'summary' => 'Children reading confidence practice',
        'source_url' => 'https://example.test/dy-ai-failure',
        'author_name' => 'Small account',
        'metrics' => [
            'likes' => 1000,
            'comments' => 100,
            'shares' => 30,
            'growth_rate' => 100,
            'relative_ratio' => 8,
        ],
        'published_at' => now()->subHour(),
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);

    $topic = app(TopicRadarClusterer::class)->cluster($rule, collect([$discovery]))->sole();

    expect($topic->status)->toBe('analysis_pending')
        ->and($topic->title)->toBe('Children reading confidence')
        ->and($topic->discoveries)->toHaveCount(1)
        ->and(UserTransaction::query()->where('user_id', $user->id)->count())->toBe(0);
});

it('builds order-independent connected components for bridge titles', function () {
    config()->set('ai_gateway.yunwu_api_key', '');
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    AiApiIntegration::query()->where('category', AiApiIntegration::CATEGORY_CHAT)->delete();
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT,
        'name' => 'Disabled topic chat',
        'provider' => 'test',
        'base_url' => 'https://chat.example.test/v1',
        'api_key' => '',
        'model' => 'topic-test-model',
        'endpoint_path' => '/chat/completions',
        'enabled' => true,
        'is_default' => true,
    ]);
    $discoveries = collect([
        ['bridge-c', 'gamma delta epsilon zeta'],
        ['bridge-a', 'alpha beta gamma delta'],
        ['bridge-b', 'alpha beta gamma delta epsilon zeta'],
    ])->map(fn (array $item) => TopicRadarDiscovery::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'wechat',
        'source_type' => 'keyword',
        'external_id' => $item[0],
        'identity_hash' => hash('sha256', 'wechat:'.$item[0]),
        'title' => $item[1],
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]));

    $topics = app(TopicRadarClusterer::class)->cluster($rule, $discoveries);

    expect($topics)->toHaveCount(1)
        ->and($topics->sole()->discoveries)->toHaveCount(3)
        ->and($topics->sole()->total_score)->toBe(4.44)
        ->and($topics->sole()->scores['reason'])->toContain('evidence_count=3', 'platform_count=1');
});

it('appends stronger evidence without changing the deterministic topic identity', function () {
    config()->set('ai_gateway.yunwu_api_key', '');
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user) + [
        'keywords' => ['children'],
        'minimum_interactions' => 100,
        'lookback_days' => 7,
    ]);
    AiApiIntegration::query()->where('category', AiApiIntegration::CATEGORY_CHAT)->delete();
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT,
        'name' => 'Disabled topic chat',
        'provider' => 'test',
        'base_url' => 'https://chat.example.test/v1',
        'api_key' => '',
        'model' => 'topic-test-model',
        'endpoint_path' => '/chat/completions',
        'enabled' => true,
        'is_default' => true,
    ]);
    $first = TopicRadarDiscovery::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'douyin',
        'source_type' => 'keyword',
        'external_id' => 'dy-stable-1',
        'identity_hash' => hash('sha256', 'douyin:dy-stable-1'),
        'title' => 'Help children speak English',
        'summary' => 'A home routine.',
        'source_url' => 'https://example.test/dy-stable-1',
        'author_name' => 'First author',
        'metrics' => ['likes' => 100, 'growth_rate' => 100],
        'published_at' => now()->subHour(),
        'first_seen_at' => now()->subHour(),
        'last_seen_at' => now()->subHour(),
    ]);
    app(TopicRadarClusterer::class)->cluster($rule, collect([$first]));

    $stronger = TopicRadarDiscovery::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'xiaohongshu',
        'source_type' => 'keyword',
        'external_id' => 'xhs-stable-2',
        'identity_hash' => hash('sha256', 'xiaohongshu:xhs-stable-2'),
        'title' => 'Help children speak English confidently',
        'summary' => 'A stronger cross-platform signal.',
        'source_url' => 'https://example.test/xhs-stable-2',
        'author_name' => 'Second author',
        'metrics' => [
            'likes' => 2000,
            'comments' => 100,
            'shares' => 50,
            'growth_rate' => 200,
            'relative_ratio' => 10,
        ],
        'published_at' => now(),
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);
    $topic = app(TopicRadarClusterer::class)->cluster($rule, collect([$stronger]))->sole();

    expect(TopicRadarTopic::query()->where('topic_radar_rule_id', $rule->id)->count())->toBe(1)
        ->and($topic->discovery_count)->toBe(2)
        ->and($topic->discoveries)->toHaveCount(2);
});

it('rechecks locked topic state and final evidence before saving a cluster', function () {
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user) + [
        'minimum_interactions' => 10,
        'lookback_days' => 7,
    ]);
    AiApiIntegration::query()->where('category', AiApiIntegration::CATEGORY_CHAT)->delete();
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT,
        'name' => 'Concurrent state chat',
        'provider' => 'test',
        'base_url' => 'https://chat.example.test/v1',
        'api_key' => 'chat-test-key',
        'model' => 'topic-test-model',
        'endpoint_path' => '/chat/completions',
        'enabled' => true,
        'is_default' => true,
    ]);
    $existing = TopicRadarDiscovery::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'douyin',
        'source_type' => 'keyword',
        'external_id' => 'locked-existing',
        'identity_hash' => hash('sha256', 'douyin:locked-existing'),
        'title' => 'Children speak English confidently',
        'metrics' => ['likes' => 500, 'growth_rate' => 100, 'relative_ratio' => 8],
        'published_at' => now(),
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);
    $topic = TopicRadarTopic::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'canonical_key' => 'locked-topic-key',
        'title' => 'Children speak English confidently',
        'status' => 'pending',
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);
    $topic->discoveries()->attach($existing->id);
    $incoming = TopicRadarDiscovery::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'xiaohongshu',
        'source_type' => 'keyword',
        'external_id' => 'locked-incoming',
        'identity_hash' => hash('sha256', 'xiaohongshu:locked-incoming'),
        'title' => 'Children speak English confidently at home',
        'metrics' => ['likes' => 600, 'growth_rate' => 100, 'relative_ratio' => 8],
        'published_at' => now(),
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);
    Http::fake(function () use ($topic, $rule, $user) {
        $topic->newQuery()->whereKey($topic->id)->update(['status' => 'adopted']);
        $concurrent = TopicRadarDiscovery::query()->create([
            'user_id' => $user->id,
            'topic_radar_rule_id' => $rule->id,
            'source_platform' => 'wechat',
            'source_type' => 'keyword',
            'external_id' => 'locked-concurrent',
            'identity_hash' => hash('sha256', 'wechat:locked-concurrent'),
            'title' => 'Children speak English confidently every day',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);
        $topic->discoveries()->attach($concurrent->id);

        return Http::response(['error' => 'analysis unavailable'], 500);
    });

    $result = app(TopicRadarClusterer::class)->cluster($rule, collect([$incoming]))->sole();

    expect($result->status)->toBe('adopted')
        ->and($result->canonical_key)->toBe('locked-topic-key')
        ->and($result->discovery_count)->toBe(3)
        ->and($result->evidence_count)->toBe(3)
        ->and($result->source_count)->toBe(3)
        ->and($result->discoveries)->toHaveCount(3);
});

it('reuses a concurrently created similar topic even when its canonical key differs', function () {
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user) + ['minimum_interactions' => 10]);
    AiApiIntegration::query()->where('category', AiApiIntegration::CATEGORY_CHAT)->delete();
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT,
        'name' => 'Concurrent topic chat',
        'provider' => 'test',
        'base_url' => 'https://chat.example.test/v1',
        'api_key' => 'chat-test-key',
        'model' => 'topic-test-model',
        'endpoint_path' => '/chat/completions',
        'enabled' => true,
        'is_default' => true,
    ]);
    $incoming = TopicRadarDiscovery::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'douyin',
        'source_type' => 'keyword',
        'external_id' => 'concurrent-incoming',
        'identity_hash' => hash('sha256', 'douyin:concurrent-incoming'),
        'title' => 'Help children speak English confidently',
        'metrics' => ['likes' => 1000, 'growth_rate' => 100, 'relative_ratio' => 8],
        'published_at' => now(),
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);
    Http::fake(function () use ($rule, $user) {
        $concurrent = TopicRadarDiscovery::query()->create([
            'user_id' => $user->id,
            'topic_radar_rule_id' => $rule->id,
            'source_platform' => 'xiaohongshu',
            'source_type' => 'keyword',
            'external_id' => 'concurrent-existing',
            'identity_hash' => hash('sha256', 'xiaohongshu:concurrent-existing'),
            'title' => 'Help children speak English confidently at home',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);
        $topic = TopicRadarTopic::query()->create([
            'user_id' => $user->id,
            'topic_radar_rule_id' => $rule->id,
            'canonical_key' => 'different-concurrent-key',
            'title' => 'Help children speak English confidently at home',
            'status' => 'worth_following',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);
        $topic->discoveries()->attach($concurrent->id);

        return Http::response(['error' => 'analysis unavailable'], 500);
    });

    $result = app(TopicRadarClusterer::class)->cluster($rule, collect([$incoming]))->sole();

    expect(TopicRadarTopic::query()->where('topic_radar_rule_id', $rule->id)->count())->toBe(1)
        ->and($result->canonical_key)->toBe('different-concurrent-key')
        ->and($result->status)->toBe('worth_following')
        ->and($result->discoveries)->toHaveCount(2);
});

it('records the discovery that supplied each aggregate component maximum', function () {
    config()->set('ai_gateway.yunwu_api_key', '');
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user) + [
        'keywords' => ['alpha', 'beta'],
        'minimum_interactions' => 100,
    ]);
    AiApiIntegration::query()->where('category', AiApiIntegration::CATEGORY_CHAT)->delete();
    $relevance = TopicRadarDiscovery::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'douyin',
        'source_type' => 'keyword',
        'external_id' => 'component-relevance',
        'identity_hash' => hash('sha256', 'douyin:component-relevance'),
        'title' => 'alpha beta gamma delta',
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);
    $interaction = TopicRadarDiscovery::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'source_platform' => 'xiaohongshu',
        'source_type' => 'keyword',
        'external_id' => 'component-interaction',
        'identity_hash' => hash('sha256', 'xiaohongshu:component-interaction'),
        'title' => 'alpha gamma delta epsilon',
        'summary' => 'High interaction evidence',
        'source_url' => 'https://example.test/component-interaction',
        'author_name' => 'Interaction author',
        'metrics' => ['likes' => 2000, 'comments' => 100, 'shares' => 50, 'relative_ratio' => 8],
        'published_at' => now(),
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);

    $topic = app(TopicRadarClusterer::class)->cluster($rule, collect([$interaction, $relevance]))->sole();
    $evidence = $topic->scores['component_evidence'];

    expect($evidence['relevance']['discovery_id'])->toBe($relevance->id)
        ->and($evidence['interaction']['discovery_id'])->toBe($interaction->id)
        ->and($evidence['cross_platform']['source'])->toBe('group')
        ->and($topic->scores['reason'])->toContain(
            'relevance from discovery_id='.$relevance->id,
            'interaction from discovery_id='.$interaction->id,
            'cross_platform from group',
        );
});

it('records dynamic suggestions and learns only on matched expanded keywords', function () {
    $user = topicRadarUser();
    $rule = TopicRadarRule::query()->create(radarRuleData($user));
    $service = app(TopicRadarKeywordService::class);

    $service->recordSuggestions($rule, [' confidence ', 'Confidence', 'boundaries'], 'platform_suggestion');
    $service->recordSuggestions($rule, ['confidence'], 'platform_suggestion');
    $seed = TopicRadarKeyword::query()->where('topic_radar_rule_id', $rule->id)->where('keyword', 'children')->sole();
    $seed->forceFill(['weight' => 2])->save();
    $confidence = TopicRadarKeyword::query()->where('topic_radar_rule_id', $rule->id)->where('keyword', 'confidence')->sole();
    $topic = TopicRadarTopic::query()->create([
        'user_id' => $user->id,
        'topic_radar_rule_id' => $rule->id,
        'title' => 'Confident children',
        'keywords' => ['children', 'confidence'],
        'status' => 'pending',
        'first_seen_at' => now(),
        'last_seen_at' => now(),
    ]);

    $service->applyFeedback($topic, 'worth_following');
    $afterFollowing = $confidence->fresh();
    $service->applyFeedback($topic, 'worth_following');
    $afterFollowingAgain = $confidence->fresh();
    $service->applyFeedback($topic, 'adopted');
    $afterAdopted = $confidence->fresh();
    $service->applyFeedback($topic, 'adopted');
    $afterAdoptedAgain = $confidence->fresh();
    $service->applyFeedback($topic, 'irrelevant');
    $afterIrrelevant = $confidence->fresh();
    $service->applyFeedback($topic, 'irrelevant');
    $afterIrrelevantAgain = $confidence->fresh();

    expect($seed->source)->toBe('seed')
        ->and($seed->weight)->toBe(2.0)
        ->and($seed->fresh()->weight)->toBe(2.0)
        ->and($confidence->source)->toBe('platform_suggestion')
        ->and($confidence->hit_count)->toBe(2)
        ->and(TopicRadarKeyword::query()->where('topic_radar_rule_id', $rule->id)->where('keyword', 'confidence')->count())->toBe(1)
        ->and($afterFollowing->weight)->toBeGreaterThan(1.0)
        ->and($afterFollowingAgain->weight)->toBe($afterFollowing->weight)
        ->and($afterAdopted->weight)->toBeGreaterThan($afterFollowing->weight)
        ->and($afterAdoptedAgain->weight)->toBe($afterAdopted->weight)
        ->and($afterIrrelevant->weight)->toBeLessThan($afterAdopted->weight)
        ->and($afterIrrelevantAgain->weight)->toBe($afterIrrelevant->weight)
        ->and($afterIrrelevant->source_metadata['failure_count'])->toBe(1)
        ->and($topic->fresh()->scores['feedback']['last_applied_status'])->toBe('irrelevant')
        ->and(TopicRadarKeyword::query()->where('topic_radar_rule_id', $rule->id)->where('keyword', 'boundaries')->value('weight'))->toBe(1.0);
});
