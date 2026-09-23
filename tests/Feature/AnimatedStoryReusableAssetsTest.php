<?php

use App\Http\Controllers\User\StorybookVideoController;

function normalizeAnimatedStoryPlanForTest(array $decoded, array $lines): array
{
    $controller = app(StorybookVideoController::class);
    $method = new ReflectionMethod($controller, 'normalizeAnimatedStoryPlan');
    $method->setAccessible(true);

    return $method->invoke($controller, $decoded, $lines);
}

it('promotes repeated scenes into reusable assets and links every matching shot', function () {
    $lines = [
        'Little Fox ran to the bus stop.',
        'The bus stop was empty.',
        'Little Fox waited at the bus stop.',
    ];

    $plan = normalizeAnimatedStoryPlanForTest([
        'assets' => [
            'characters' => [[
                'id' => 'little-fox',
                'name' => '小狐狸',
                'role' => '主角',
                'visual' => '橙色小狐狸，白色脸颊，穿黄色上衣和蓝色背带裤。',
                'personality' => '活泼但容易着急。',
                'notes' => '所有镜头保持外貌和服装一致。',
            ]],
            'scenes' => [],
            'props' => [],
            'costumes' => [],
        ],
        'shots' => [
            [
                'id' => 1,
                'recommended_edit_duration' => 4,
                'english' => $lines[0],
                'chinese' => '小狐狸跑向校车站。',
                'scene' => '清晨的校车站，小狐狸背着书包跑来。',
                'emotion' => '着急',
                'linked_assets' => '小狐狸',
                'image_prompt' => '清晨校车站，小狐狸背着书包跑来，儿童绘本风格，不要文字。',
                'story_fact' => '小狐狸来到校车站。',
                'animation_beats' => '0-2秒跑来，2-4秒停下喘气。',
            ],
            [
                'id' => 2,
                'recommended_edit_duration' => 4,
                'english' => $lines[1],
                'chinese' => '校车站空空的。',
                'scene' => '同一个校车站，路边站牌和清晨街道保持一致。',
                'emotion' => '失落',
                'linked_assets' => '小狐狸',
                'image_prompt' => '同一个校车站，小狐狸望着空路，儿童绘本风格，不要文字。',
                'story_fact' => '校车已经离开。',
                'animation_beats' => '0-4秒小狐狸低头停住。',
            ],
            [
                'id' => 3,
                'recommended_edit_duration' => 4,
                'english' => $lines[2],
                'chinese' => '小狐狸在校车站等待。',
                'scene' => '同一个校车站，小狐狸站在站牌旁等待。',
                'emotion' => '期待',
                'linked_assets' => '小狐狸',
                'image_prompt' => '同一个校车站，小狐狸站在站牌旁等待，儿童绘本风格，不要文字。',
                'story_fact' => '小狐狸等待下一班校车。',
                'animation_beats' => '0-4秒小狐狸抬头看路口。',
            ],
        ],
        'publish' => [
            'title' => '小狐狸赶校车',
            'description' => '小狐狸学会珍惜时间的故事',
            'tags' => ['绘本'],
        ],
    ], $lines);

    expect($plan['assets']['scenes'])
        ->toHaveCount(1)
        ->and($plan['assets']['scenes'][0]['name'])->toBe('校车站')
        ->and($plan['assets']['scenes'][0]['usage'])->toContain('第1、2、3镜头');

    foreach ($plan['shots'] as $shot) {
        expect($shot['linked_assets'])->toContain('校车站');
    }
});

it('promotes repeated props into reusable assets and links every matching shot', function () {
    $lines = [
        'Little Fox grabbed his schoolbag.',
        'The schoolbag fell open.',
        'He carried the schoolbag again.',
    ];

    $plan = normalizeAnimatedStoryPlanForTest([
        'assets' => [
            'characters' => [[
                'id' => 'little-fox',
                'name' => '小狐狸',
                'role' => '主角',
                'visual' => '橙色小狐狸，白色脸颊。',
                'personality' => '认真。',
                'notes' => '保持外貌一致。',
            ]],
            'scenes' => [],
            'props' => [],
            'costumes' => [],
        ],
        'shots' => array_map(fn (string $line, int $index) => [
            'id' => $index + 1,
            'recommended_edit_duration' => 4,
            'english' => $line,
            'chinese' => ['小狐狸抓起书包。', '书包打开了。', '他又背起书包。'][$index],
            'scene' => ['卧室里，小狐狸抓起蓝色书包。', '校车站地面，蓝色书包打开。', '小狐狸重新背起蓝色书包。'][$index],
            'emotion' => '着急',
            'linked_assets' => '小狐狸',
            'image_prompt' => ['卧室里，小狐狸抓起蓝色书包，不要文字。', '校车站地面，蓝色书包打开，不要文字。', '小狐狸重新背起蓝色书包，不要文字。'][$index],
            'story_fact' => '只表现当前句剧情。',
            'animation_beats' => '0-4秒完成当前动作。',
        ], $lines, array_keys($lines)),
        'publish' => [
            'title' => '小狐狸和书包',
            'description' => '一个关于准备上学的小故事',
            'tags' => ['绘本'],
        ],
    ], $lines);

    expect($plan['assets']['props'])
        ->toHaveCount(1)
        ->and($plan['assets']['props'][0]['name'])->toBe('书包');

    foreach ($plan['shots'] as $shot) {
        expect($shot['linked_assets'])->toContain('书包');
    }
});
