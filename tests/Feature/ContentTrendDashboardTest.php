<?php

use App\Models\User;
use App\Services\ContentSources\ContentTrendRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function trendDashboardUser(): User
{
    return User::query()->create([
        'phone' => '13800138088',
        'nick_name' => 'Trend Dashboard User',
    ]);
}

it('loads multiple hot lists and persists trend signals', function () {
    config()->set('content_trends.sources', [
        'weibo' => [
            'platform' => 'weibo',
            'title' => '微博',
            'list_label' => '热搜榜',
            'group' => 'general',
            'provider' => 'dailyhot',
            'route' => 'weibo',
        ],
        'zhihu' => [
            'platform' => 'zhihu',
            'title' => '知乎',
            'list_label' => '热榜',
            'group' => 'general',
            'provider' => 'dailyhot',
            'route' => 'zhihu',
        ],
    ]);
    config()->set('content_trends.dailyhot_driver', 'dailyhot');
    config()->set('content_trends.dailyhot_base_url', 'https://hot.example.test');

    Http::fake([
        'hot.example.test/weibo*' => Http::response([
            'code' => 200,
            'updateTime' => '2026-07-29T09:00:00+08:00',
            'data' => [
                ['id' => 'w-1', 'title' => 'AI教育进入课堂', 'hot' => 980000, 'url' => 'https://weibo.test/1'],
            ],
        ]),
        'hot.example.test/zhihu*' => Http::response([
            'code' => 200,
            'updateTime' => '2026-07-29T09:00:00+08:00',
            'data' => [
                ['id' => 'z-1', 'title' => 'AI教育进入课堂', 'hot' => 680000, 'url' => 'https://zhihu.test/1'],
            ],
        ]),
    ]);

    $response = $this->actingAs(trendDashboardUser(), 'web')
        ->getJson('/user/content-trends?refresh=true&platforms=weibo,zhihu');

    $response->assertOk()
        ->assertJsonPath('data.groups.0.cards.0.platform', 'weibo')
        ->assertJsonPath('data.groups.0.cards.0.items.0.keyword_groups.0', '教育培训')
        ->assertJsonPath('data.groups.0.cards.0.items.0.platform_count', 2)
        ->assertJsonPath('data.stats.cross_platform_topics', 1);

    $this->assertDatabaseCount('content_trend_snapshots', 2);
    $this->assertDatabaseCount('content_trend_entries', 2);
    $this->assertDatabaseHas('content_trend_topics', [
        'title' => 'AI教育进入课堂',
        'platform_count' => 2,
    ]);
});

it('persists rank movement and duration across snapshots', function () {
    $recorder = app(ContentTrendRecorder::class);
    $source = [
        'platform' => 'weibo',
        'title' => '微博',
        'list_label' => '热搜榜',
        'group' => 'general',
        'provider' => 'dailyhot',
        'route' => 'weibo',
    ];

    Carbon::setTestNow('2026-07-29 09:00:00');
    $recorder->record($source, [
        ['external_id' => 'one', 'title' => '孩子暑期阅读', 'rank' => 5, 'heat' => 100],
    ], now());

    Carbon::setTestNow('2026-07-29 11:30:00');
    $recorder->record($source, [
        ['external_id' => 'one', 'title' => '孩子暑期阅读', 'rank' => 2, 'heat' => 300],
    ], now());

    $response = $this->actingAs(trendDashboardUser(), 'web')
        ->getJson('/user/content-trends?platforms=weibo');

    $response->assertOk()
        ->assertJsonPath('data.groups.0.cards.0.items.0.rank_delta', 3)
        ->assertJsonPath('data.groups.0.cards.0.items.0.duration_minutes', 150);

    Carbon::setTestNow();
});
