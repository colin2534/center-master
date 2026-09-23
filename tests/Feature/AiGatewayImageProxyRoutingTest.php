<?php

use App\Models\AiApiIntegration;
use App\Services\AiGateway\AiGatewayService;

it('routes yunwu image generation through the configured server proxy', function () {
    config(['ai_gateway.proxy' => 'http://127.0.0.1:7890']);

    $integration = new AiApiIntegration([
        'provider' => 'yunwu',
        'base_url' => 'https://yunwu.ai/v1',
    ]);
    $method = new ReflectionMethod(AiGatewayService::class, 'imageRequestOptions');
    $method->setAccessible(true);
    $options = $method->invoke(
        app(AiGatewayService::class),
        'https://yunwu.ai/v1/images/generations',
        $integration,
        180
    );

    expect($options['proxy'] ?? null)->toBe('http://127.0.0.1:7890')
        ->and(data_get($options, 'curl.'.CURLOPT_NOPROXY))->toBe('')
        ->and(data_get($options, 'curl.'.CURLOPT_HTTP_VERSION))->toBe(CURL_HTTP_VERSION_1_1)
        ->and(data_get($options, 'curl.'.CURLOPT_TCP_KEEPALIVE))->toBe(1);
});

it('routes openlux image generation through the configured server proxy', function () {
    config(['ai_gateway.proxy' => 'http://127.0.0.1:7897']);

    $integration = new AiApiIntegration([
        'provider' => 'openlux',
        'base_url' => 'https://api.openlux.ai/v1',
    ]);
    $method = new ReflectionMethod(AiGatewayService::class, 'imageRequestOptions');
    $method->setAccessible(true);
    $options = $method->invoke(
        app(AiGatewayService::class),
        'https://api.openlux.ai/v1/images/generations',
        $integration,
        180
    );

    expect($options['proxy'] ?? null)->toBe('http://127.0.0.1:7897')
        ->and(data_get($options, 'curl.'.CURLOPT_NOPROXY))->toBe('')
        ->and(data_get($options, 'curl.'.CURLOPT_HTTP_VERSION))->toBe(CURL_HTTP_VERSION_1_1);
});

it('routes toapis image generation through the configured server proxy', function () {
    config(['ai_gateway.proxy' => 'http://127.0.0.1:7897']);

    $integration = new AiApiIntegration([
        'provider' => 'toapis',
        'base_url' => 'https://toapis.com/v1',
    ]);
    $method = new ReflectionMethod(AiGatewayService::class, 'imageRequestOptions');
    $method->setAccessible(true);
    $options = $method->invoke(
        app(AiGatewayService::class),
        'https://toapis.com/v1/images/generations',
        $integration,
        180
    );

    expect($options['proxy'] ?? null)->toBe('http://127.0.0.1:7897')
        ->and(data_get($options, 'curl.'.CURLOPT_NOPROXY))->toBe('')
        ->and(data_get($options, 'curl.'.CURLOPT_HTTP_VERSION))->toBe(CURL_HTTP_VERSION_1_1);
});

it('builds the default image integration from toapis settings', function () {
    config([
        'ai_gateway.toapis_base_url' => 'https://toapis.com/v1',
        'ai_gateway.toapis_api_key' => 'toapis-test-key',
        'ai_gateway.default_image_model' => 'gpt-image-2',
    ]);

    $image = collect(AiApiIntegration::defaultDefinitions())
        ->firstWhere('category', AiApiIntegration::CATEGORY_IMAGE);
    $model = collect(config('ai_gateway.model_catalog'))
        ->firstWhere('model', 'gpt-image-2');

    expect($image['name'])->toBe('ToAPIs GPT Image 2')
        ->and($image['provider'])->toBe('toapis')
        ->and($image['base_url'])->toBe('https://toapis.com/v1')
        ->and($image['api_key'])->toBe('toapis-test-key')
        ->and($model['provider'])->toBe('toapis');
});

it('keeps direct yunwu access when no application proxy is configured', function () {
    config(['ai_gateway.proxy' => '']);

    $integration = new AiApiIntegration(['provider' => 'yunwu']);
    $method = new ReflectionMethod(AiGatewayService::class, 'imageRequestOptions');
    $method->setAccessible(true);
    $options = $method->invoke(
        app(AiGatewayService::class),
        'https://yunwu.ai/v1/images/generations',
        $integration,
        180
    );

    expect($options)->not->toHaveKey('proxy')
        ->and(data_get($options, 'curl.'.CURLOPT_NOPROXY))->toBe('yunwu.ai');
});
