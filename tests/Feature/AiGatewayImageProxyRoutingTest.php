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

it('reads the image default from the category database instead of environment definitions', function () {
    $image = AiApiIntegration::create(['category' => 'image', 'name' => 'Configured ToAPIs', 'provider' => 'toapis',
        'base_url' => 'https://toapis.com/v1', 'api_key' => 'test-key', 'model' => 'gpt-image-2', 'enabled' => true, 'is_default' => true]);
    expect(AiApiIntegration::requireDefault('image')->id)->toBe($image->id);
    expect(collect(\App\Services\AiGateway\AiCategoryCatalog::models())->firstWhere('type', 'image')['provider'])->toBe('toapis');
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
