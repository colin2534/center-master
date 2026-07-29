<?php

use Illuminate\Http\Client\Factory;

it('bypasses the machine proxy for yunwu hosts globally', function () {
    $factory = app(Factory::class);
    $property = new ReflectionProperty($factory, 'globalOptions');
    $options = $property->getValue($factory);

    expect(data_get($options, 'curl.'.CURLOPT_NOPROXY))
        ->toBe('yunwu.ai,.yunwu.ai');
});
