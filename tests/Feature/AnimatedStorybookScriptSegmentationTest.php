<?php

use App\Http\Controllers\User\StorybookVideoController;
use Illuminate\Http\Client\PendingRequest;

function invokeStorybookPrivate(string $method, array $arguments = []): mixed
{
    $reflection = new ReflectionMethod(StorybookVideoController::class, $method);
    $reflection->setAccessible(true);

    return $reflection->invoke(app(StorybookVideoController::class), ...$arguments);
}

it('segments the same story consistently regardless of manual line breaks', function () {
    $withManualBreaks = <<<'TEXT'
One morning, Mommy Rabbit was going out. She said to Bunny,
"Don't open the door for strangers." Bunny nodded.
Soon, knock, knock! Bunny listened carefully.
TEXT;
    $continuous = 'One morning, Mommy Rabbit was going out. She said to Bunny, "Don\'t open the door for strangers." Bunny nodded. Soon, knock, knock! Bunny listened carefully.';

    $manual = invokeStorybookPrivate('splitStoryScript', [$withManualBreaks]);
    $plain = invokeStorybookPrivate('splitStoryScript', [$continuous]);

    expect($manual)->toBe($plain)
        ->and($plain)->toHaveCount(5)
        ->and($plain[1])->toContain('She said to Bunny')
        ->and($plain[2])->toBe('Bunny nodded.');
});

it('segments Chinese sentences without requiring whitespace after punctuation', function () {
    $segments = invokeStorybookPrivate('splitStoryScript', ['小兔认真听。门外又响了！它没有开门。兔妈妈回来了。']);

    expect($segments)->toBe(['小兔认真听。', '门外又响了！', '它没有开门。', '兔妈妈回来了。']);
});

it('applies the configured proxy to animated story planning requests', function () {
    config([
        'ai_gateway.proxy' => 'http://127.0.0.1:7890',
        'ai_gateway.storybook_plan_connect_timeout' => 20,
        'ai_gateway.storybook_plan_timeout' => 240,
    ]);

    /** @var PendingRequest $request */
    $request = invokeStorybookPrivate('animatedStoryPlanRequest', ['test-key']);
    $property = new ReflectionProperty(PendingRequest::class, 'options');
    $property->setAccessible(true);
    $options = $property->getValue($request);

    expect($options['proxy'] ?? null)->toBe('http://127.0.0.1:7890')
        ->and(data_get($options, 'curl.'.CURLOPT_NOPROXY))->toBe('');
});

it('accepts semantic shot counts that differ from source sentence counts', function () {
    $lines = ['Bunny heard a knock.', 'She looked through the window.'];
    $shot = [
        'recommended_edit_duration' => 5,
        'english' => implode(' ', $lines),
        'chinese' => '小兔听到敲门声，走到窗边向外看。',
        'scene' => '小兔从门边走向窗户，谨慎观察门外。',
        'emotion' => '警觉',
        'linked_assets' => '小兔、兔子家',
        'image_prompt' => '儿童动画画面，小兔站在窗边谨慎向外看，室内木门在后方，不要文字。',
        'story_fact' => '小兔只观察门外，没有开门。',
        'animation_beats' => '0-2秒转头，2-4秒走到窗边，4-5秒停住观察。',
    ];

    $plan = invokeStorybookPrivate('normalizeAnimatedStoryPlan', [[
        'assets' => [
            'characters' => [[
                'id' => 'bunny',
                'name' => '小兔',
                'role' => '主角',
                'visual' => '白色小兔，穿蓝色背带裤。',
                'personality' => '谨慎勇敢',
                'notes' => '外貌保持一致',
            ]],
            'scenes' => [],
            'props' => [],
            'costumes' => [],
        ],
        'shots' => [$shot],
        'publish' => [
            'title' => '勇敢的小兔',
            'description' => '小兔谨慎观察门外动静的儿童故事。',
            'tags' => ['儿童故事'],
        ],
    ], $lines]);

    expect($plan['shots'])->toHaveCount(1)
        ->and($plan['shots'][0]['english'])->toBe(implode(' ', $lines));
});
