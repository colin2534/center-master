<?php

use App\Models\ContentMaterial;
use App\Models\ContentSource;
use App\Models\ContentTrendEntry;
use App\Models\ContentTrendSnapshot;
use App\Models\ContentTrendTopic;
use App\Models\TopicRadarDiscovery;
use App\Models\TopicRadarKeyword;
use App\Models\TopicRadarRule;
use App\Models\TopicRadarTopic;
use App\Models\User;
use App\Services\ContentSources\MooreWechatContentSourceService;
use App\Services\TopicRadar\StoredTopicRadarDiscoveryProvider;
use App\Services\TopicRadar\TikHubTopicRadarDiscoveryProvider;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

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
        && $request['sort_type'] === 0
        && $request['publish_time'] === 7
        && $request['search_id'] === '');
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

    $this->actingAs($user, 'web')->postJson('/user/topic-radar/scan', ['rule_id' => $ruleId])
        ->assertOk()
        ->assertJsonPath('data.selected', 6);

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

    $candidateId = $this->actingAs($user, 'web')
        ->postJson('/user/topic-radar/scan', ['rule_id' => $ruleId])
        ->json('data.candidates.0.id');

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

    $this->actingAs($user, 'web')->postJson('/user/topic-radar/scan', ['rule_id' => $ruleId])->assertOk();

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

    $this->actingAs($user, 'web')->postJson('/user/topic-radar/scan', ['rule_id' => $ruleId])
        ->assertOk()
        ->assertJsonPath('data.selected', 1)
        ->assertJsonPath('data.diagnostics.materials_keyword_matched', 1)
        ->assertJsonPath('data.diagnostics.materials_selected', 1);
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
