<?php

use App\Services\TopicRadar\TopicRadarDiscoveryNormalizer;

dataset('topic radar platform payloads', [
    'douyin' => ['douyin', [
        'aweme_id' => 'dy-123',
        'desc' => 'A Douyin discovery',
        'share_info' => ['share_url' => 'https://www.douyin.com/video/dy-123'],
        'author' => ['nickname' => 'Douyin Author', 'sec_uid' => 'sec-123'],
        'video' => ['cover' => ['url_list' => ['https://cdn.example/douyin.jpg']]],
        'statistics' => ['digg_count' => 12, 'comment_count' => 3, 'share_count' => 2, 'play_count' => 100],
        'cha_list' => [['cha_name' => 'parenting']],
        'create_time' => 1_704_067_200,
    ]],
    'xiaohongshu' => ['xiaohongshu', [
        'note_id' => 'xhs-123',
        'display_title' => 'An XHS discovery',
        'desc' => 'A useful Xiaohongshu note',
        'share_url' => 'https://www.xiaohongshu.com/explore/xhs-123',
        'user' => ['nickname' => 'XHS Author', 'user_id' => 'xhs-user-123'],
        'cover' => ['url' => 'https://cdn.example/xhs.jpg'],
        'interact_info' => ['liked_count' => 8, 'collected_count' => 5, 'comment_count' => 1, 'share_count' => 2],
        'tag_list' => ['education'],
        'time' => 1_704_067_200,
    ]],
    'wechat' => ['wechat', [
        'appmsgid' => 'wx-123',
        'itemidx' => 1,
        'title' => 'A WeChat discovery',
        'digest' => 'A useful WeChat article',
        'url' => 'https://mp.weixin.qq.com/s/wx-123',
        'author' => 'WeChat Author',
        'gh_username' => 'gh-123',
        'cover_url' => 'https://cdn.example/wechat.jpg',
        'read_num' => 99,
        'like_num' => 4,
        'keywords' => ['learning'],
        'publish_time' => 1_704_067_200,
    ]],
]);

it('builds the same normalized contract for all supported platforms', function (string $platform, array $payload) {
    $item = app(TopicRadarDiscoveryNormalizer::class)->normalize($platform, 'keyword', $payload);

    expect(array_keys($item))->toBe([
        'platform', 'source_type', 'external_id', 'identity_hash', 'url', 'title', 'summary',
        'author_name', 'author_external_id', 'cover_url', 'published_at', 'metrics', 'hashtags',
        'suggested_keywords', 'raw',
    ])
        ->and($item['platform'])->toBe($platform)
        ->and($item['source_type'])->toBe('keyword')
        ->and($item['external_id'])->not->toBeEmpty()
        ->and($item['identity_hash'])->toBe(hash('sha256', $platform.':'.$item['external_id']))
        ->and($item['title'])->not->toBeEmpty()
        ->and($item['metrics'])->toBeArray()
        ->and($item['raw'])->toBe($payload);
})->with('topic radar platform payloads');

it('derives keyword suggestions from Douyin challenge names without adding them to hashtags', function () {
    $item = app(TopicRadarDiscoveryNormalizer::class)->normalize('douyin', 'keyword', [
        'aweme_id' => 'dy-suggestions',
        'desc' => 'Parenting ideas',
        'cha_list' => [
            ['cha_name' => 'parenting'],
            ['cha_name' => 'bedtime routine'],
        ],
    ]);

    expect($item['hashtags'])->toBe(['parenting', 'bedtime routine'])
        ->and($item['suggested_keywords'])->toBe(['parenting', 'bedtime routine']);
});

it('keeps native platform metrics ahead of standardized metric fallbacks', function () {
    $item = app(TopicRadarDiscoveryNormalizer::class)->normalize('wechat', 'tracked_account', [
        'appmsgid' => 'wx-metrics',
        'title' => 'Metric priority',
        'read_num' => 99,
        'metrics' => ['reads' => 1200, 'likes' => 36],
    ]);

    expect($item['metrics'])->toBe(['reads' => 99, 'likes' => 36]);
});

it('keeps fallback identity stable when volatile metrics change', function () {
    $first = app(TopicRadarDiscoveryNormalizer::class)->normalize('douyin', 'keyword', [
        'desc' => '  Stable fallback title  ',
        'share_info' => ['share_url' => 'HTTPS://WWW.DOUYIN.COM/video/fallback?utm_source=feed&b=2&a=1#ignored'],
        'statistics' => ['digg_count' => 1],
        'video' => ['cover' => ['url_list' => ['https://cdn.example/first.jpg']]],
    ]);
    $second = app(TopicRadarDiscoveryNormalizer::class)->normalize('douyin', 'keyword', [
        'desc' => 'Stable fallback title',
        'share_info' => ['share_url' => 'https://www.douyin.com/video/fallback?a=1&b=2'],
        'statistics' => ['digg_count' => 999],
        'video' => ['cover' => ['url_list' => ['https://cdn.example/second.jpg']]],
    ]);

    expect($first['external_id'])->toBeNull()
        ->and($first['identity_hash'])->toBe($second['identity_hash']);
});

it('falls back to author publication time and normalized title when URL is absent', function () {
    $first = app(TopicRadarDiscoveryNormalizer::class)->normalize('douyin', 'keyword', [
        'desc' => '  Bedtime   routine ',
        'author' => ['sec_uid' => 'author-1'],
        'create_time' => 1_704_067_200,
        'statistics' => ['digg_count' => 1],
    ]);
    $second = app(TopicRadarDiscoveryNormalizer::class)->normalize('douyin', 'keyword', [
        'desc' => 'bedtime routine',
        'author' => ['sec_uid' => 'author-1'],
        'create_time' => 1_704_067_200,
        'statistics' => ['digg_count' => 999],
    ]);

    expect($first['external_id'])->toBeNull()
        ->and($first['identity_hash'])->toBe($second['identity_hash']);
});

it('returns no discovery when a payload has no stable identity fields', function () {
    $item = app(TopicRadarDiscoveryNormalizer::class)->normalize('douyin', 'keyword', [
        'share_info' => ['share_url' => 'https://[invalid'],
        'statistics' => ['digg_count' => 999],
        'video' => ['cover' => ['url_list' => ['https://cdn.example/volatile.jpg']]],
    ]);

    expect($item)->toBeNull();
});
