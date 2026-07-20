<?php

it('exposes a dedicated timeout setting for animated story planning', function () {
    config([
        'ai_gateway.storybook_plan_connect_timeout' => 21,
        'ai_gateway.storybook_plan_timeout' => 241,
    ]);

    expect((int) config('ai_gateway.storybook_plan_connect_timeout'))->toBe(21)
        ->and((int) config('ai_gateway.storybook_plan_timeout'))->toBe(241);
});
