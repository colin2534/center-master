<?php

it('exposes the approved compact model catalog without apikey fun', function () {
    $catalog = collect(config('ai_gateway.model_catalog'));
    $models = $catalog->pluck('model')->all();

    expect($models)->toContain(
        'gpt-5.6-sol', 'deepseek-chat', 'MiniMax-M2.7', 'gpt-image-2',
        'minimax-h3-comfy', 'seedance2.0特惠版',
        'hailuo-h3-cankaosheng-fast', 'hailuo-h3-cankaosheng-night', 's2-pro'
    )->and($catalog->pluck('provider')->all())->not->toContain('apikey_fun');
});
