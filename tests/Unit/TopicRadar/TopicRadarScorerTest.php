<?php

use App\Models\TopicRadarDiscovery;
use App\Models\TopicRadarRule;
use App\Services\TopicRadar\TopicRadarScorer;
use Illuminate\Support\Carbon;

afterEach(function () {
    Carbon::setTestNow();
});

it('rewards relevant cross-platform rising small-account evidence with the designed weights', function () {
    Carbon::setTestNow('2026-08-09 12:00:00');
    $rule = new TopicRadarRule([
        'keywords' => ['children', 'English'],
        'minimum_interactions' => 100,
        'lookback_days' => 7,
    ]);
    $discovery = new TopicRadarDiscovery([
        'source_platform' => 'douyin',
        'title' => 'Help children speak English with confidence',
        'summary' => 'A practical English routine for children.',
        'source_url' => 'https://example.test/post/1',
        'author_name' => 'Small account',
        'metrics' => [
            'likes' => 1200,
            'collects' => 180,
            'comments' => 90,
            'shares' => 45,
            'growth_rate' => 120,
            'relative_ratio' => 8.2,
            'platform_count' => 3,
        ],
        'published_at' => now()->subHours(6),
    ]);

    $score = app(TopicRadarScorer::class)->score($discovery, $rule);

    expect($score['components'])->toBe([
        'relevance' => 25.0,
        'freshness_growth' => 15.0,
        'interaction' => 15.0,
        'relative' => 15.0,
        'cross_platform' => 10.0,
        'keyword_hits' => 10.0,
        'data_quality' => 10.0,
    ])->and($score['total'])->toBe(100.0)
        ->and($score['tier'])->toBe('T3')
        ->and($score['reason'])->toContain(
            'Relevance 25/25',
            'Freshness and growth 15/15',
            'Interaction 15/15',
            'Relative performance 15/15',
            'Cross-platform 10/10',
            'Keyword hits 10/10',
            'Data quality 10/10',
        );
});

it('keeps unavailable evidence distinguishable from a measured zero', function () {
    Carbon::setTestNow('2026-08-09 12:00:00');
    $rule = new TopicRadarRule([
        'keywords' => ['children'],
        'lookback_days' => 7,
    ]);
    $discovery = new TopicRadarDiscovery([
        'source_platform' => 'wechat',
        'title' => 'Children reading notes',
        'published_at' => now()->subDays(2),
    ]);

    $score = app(TopicRadarScorer::class)->score($discovery, $rule);

    expect($score['components']['freshness_growth'])->toBe(6.0)
        ->and($score['components']['interaction'])->toBeNull()
        ->and($score['components']['relative'])->toBeNull()
        ->and($score['components']['cross_platform'])->toBeNull()
        ->and($score['reason'])->toContain(
            'Interaction unavailable',
            'Relative performance unavailable',
            'Cross-platform unavailable',
        );
});

it('does not treat unrelated metric fields as measured interaction', function () {
    $rule = new TopicRadarRule([
        'keywords' => ['children'],
        'minimum_interactions' => 100,
    ]);
    $discovery = new TopicRadarDiscovery([
        'source_platform' => 'douyin',
        'title' => 'Children reading notes',
        'metrics' => [
            'relative_ratio' => 2,
            'platform_count' => 2,
        ],
    ]);

    $score = app(TopicRadarScorer::class)->score($discovery, $rule);

    expect($score['components']['interaction'])->toBeNull()
        ->and($score['components']['relative'])->toBe(9.0)
        ->and($score['components']['cross_platform'])->toBe(7.5);
});

it('never lets a component exceed its design allocation', function () {
    Carbon::setTestNow('2026-08-09 12:00:00');
    $rule = new TopicRadarRule([
        'keywords' => ['children', 'English', 'confidence'],
        'minimum_interactions' => 1,
        'lookback_days' => 30,
    ]);
    $discovery = new TopicRadarDiscovery([
        'source_platform' => 'douyin',
        'title' => 'Children English confidence',
        'summary' => 'children English confidence',
        'content' => 'children English confidence',
        'source_url' => 'https://example.test/post/overflow',
        'author_name' => 'Author',
        'author_external_id' => 'author-1',
        'metrics' => [
            'likes' => PHP_INT_MAX,
            'comments' => PHP_INT_MAX,
            'shares' => PHP_INT_MAX,
            'growth_rate' => PHP_INT_MAX,
            'relative_ratio' => PHP_INT_MAX,
            'platform_count' => PHP_INT_MAX,
        ],
        'raw_snapshot' => ['evidence_count' => PHP_INT_MAX],
        'published_at' => now(),
    ]);

    $score = app(TopicRadarScorer::class)->score($discovery, $rule);

    expect($score['components']['relevance'])->toBeLessThanOrEqual(25)
        ->and($score['components']['freshness_growth'])->toBeLessThanOrEqual(15)
        ->and($score['components']['interaction'])->toBeLessThanOrEqual(15)
        ->and($score['components']['relative'])->toBeLessThanOrEqual(15)
        ->and($score['components']['cross_platform'])->toBeLessThanOrEqual(10)
        ->and($score['components']['keyword_hits'])->toBeLessThanOrEqual(10)
        ->and($score['components']['data_quality'])->toBeLessThanOrEqual(10)
        ->and($score['total'])->toBeLessThanOrEqual(100);
});
