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
