<?php

use App\Models\AiApiIntegration;
use App\Models\AiGatewayModelPolicy;
use App\Services\AiGateway\AiGatewayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

it('keeps auto quality for gpt image 2 generation requests', function () {
    AiApiIntegration::query()->updateOrCreate(
        ['category' => AiApiIntegration::CATEGORY_IMAGE, 'is_default' => true],
        [
            'name' => 'Test Image Gateway',
            'provider' => 'yunwu',
            'base_url' => 'https://example.test/v1',
            'api_key' => 'test-key',
            'model' => 'gpt-image-2',
            'endpoint_path' => '/images/generations',
            'enabled' => true,
        ]
    );

    $policy = AiGatewayModelPolicy::query()->updateOrCreate(
        ['model' => 'gpt-image-2'],
        [
            'provider' => 'yunwu',
            'upstream_model' => 'gpt-image-2',
            'type' => 'image',
            'enabled' => true,
            'image_price' => 0.3,
        ]
    );

    Http::fake([
        'example.test/*' => Http::response([
            'data' => [
                ['url' => 'https://example.test/image.png'],
            ],
        ]),
    ]);

    app(AiGatewayService::class)->forwardImageGeneration(
        Request::create('/user/image-studio/generate', 'POST', [
            'prompt' => 'test prompt',
            'size' => '1536x1024',
            'quality' => '',
            'response_format' => 'url',
        ]),
        $policy
    );

    Http::assertSent(function ($request) {
        return $request->url() === 'https://example.test/v1/images/generations'
            && $request['model'] === 'gpt-image-2'
            && $request['quality'] === 'auto';
    });
});

it('falls back when image gateway routing rejects the primary model', function () {
    AiApiIntegration::query()->updateOrCreate(
        ['category' => AiApiIntegration::CATEGORY_IMAGE, 'is_default' => true],
        [
            'name' => 'Test Image Gateway',
            'provider' => 'yunwu',
            'base_url' => 'https://example.test/v1',
            'api_key' => 'test-key',
            'model' => 'gpt-image-2',
            'endpoint_path' => '/images/generations',
            'enabled' => true,
        ]
    );

    $policy = AiGatewayModelPolicy::query()->updateOrCreate(
        ['model' => 'gpt-image-2'],
        [
            'provider' => 'yunwu',
            'upstream_model' => 'gpt-image-2',
            'type' => 'image',
            'enabled' => true,
            'image_price' => 0.3,
        ]
    );

    Http::fake([
        'example.test/*' => Http::sequence()
            ->push(['error' => ['message' => 'Unknown model: gpt-image-2']], 400)
            ->push(['data' => [['url' => 'https://example.test/image.png']]], 200),
    ]);

    $response = app(AiGatewayService::class)->forwardImageGeneration(
        Request::create('/user/image-studio/generate', 'POST', [
            'prompt' => 'test prompt',
            'size' => '1536x1024',
            'quality' => 'auto',
            'response_format' => 'url',
        ]),
        $policy
    );

    expect($response->successful())->toBeTrue();
    Http::assertSentCount(2);
    Http::assertSent(function ($request) {
        return $request->url() === 'https://example.test/v1/images/generations'
            && $request['model'] === 'gpt-image-2-c'
            && $request['response_format'] === 'url';
    });
});

it('returns failure when both primary and fallback image models fail', function () {
    AiApiIntegration::query()->updateOrCreate(
        ['category' => AiApiIntegration::CATEGORY_IMAGE, 'is_default' => true],
        [
            'name' => 'Test Image Gateway',
            'provider' => 'yunwu',
            'base_url' => 'https://example.test/v1',
            'api_key' => 'test-key',
            'model' => 'gpt-image-2',
            'endpoint_path' => '/images/generations',
            'enabled' => true,
        ]
    );

    $policy = AiGatewayModelPolicy::query()->updateOrCreate(
        ['model' => 'gpt-image-2'],
        [
            'provider' => 'yunwu',
            'upstream_model' => 'gpt-image-2',
            'type' => 'image',
            'enabled' => true,
            'image_price' => 0.3,
        ]
    );

    Http::fake([
        'example.test/*' => Http::sequence()
            ->push(['error' => ['message' => 'Unknown model: gpt-image-2']], 400)
            ->push(['error' => ['message' => 'Unknown model: gpt-image-2']], 400)
    ]);

    $response = app(AiGatewayService::class)->forwardImageGeneration(
        Request::create('/user/image-studio/generate', 'POST', [
            'prompt' => 'test prompt',
            'size' => '1536x1024',
            'quality' => 'auto',
            'response_format' => 'url',
        ]),
        $policy
    );

    expect($response->successful())->toBeFalse();
    Http::assertSentCount(2);
    Http::assertSent(function ($request) {
        return $request->url() === 'https://example.test/v1/images/generations'
            && $request['model'] === 'gpt-image-2-c'
            && $request['response_format'] === 'url';
    });
});

it('uses medium quality for toapis official gpt image route when frontend sends auto', function () {
    AiApiIntegration::query()->updateOrCreate(
        ['category' => AiApiIntegration::CATEGORY_IMAGE, 'is_default' => true],
        [
            'name' => 'Test ToAPIs Image Gateway',
            'provider' => 'toapis',
            'base_url' => 'https://example.test/v1',
            'api_key' => 'test-key',
            'model' => 'gpt-image-2-official',
            'endpoint_path' => '/images/generations',
            'enabled' => true,
        ]
    );

    $policy = AiGatewayModelPolicy::query()->updateOrCreate(
        ['model' => 'gpt-image-2-official'],
        [
            'provider' => 'toapis',
            'upstream_model' => 'gpt-image-2-official',
            'type' => 'image',
            'enabled' => true,
            'image_price' => 0.3,
        ]
    );

    Http::fake([
        'example.test/v1/images/generations' => Http::response([
            'id' => 'task_img_test',
            'object' => 'generation.task',
            'model' => 'gpt-image-2',
            'status' => 'pending',
            'progress' => 0,
        ]),
        'example.test/v1/images/generations/task_img_test' => Http::response([
            'id' => 'task_img_test',
            'object' => 'generation.task',
            'model' => 'gpt-image-2',
            'status' => 'completed',
            'progress' => 100,
            'result' => [
                'type' => 'image',
                'data' => [
                    ['url' => 'https://example.test/official.png'],
                ],
            ],
        ]),
    ]);

    $response = app(AiGatewayService::class)->forwardImageGeneration(
        Request::create('/user/image-studio/generate', 'POST', [
            'prompt' => 'test prompt',
            'size' => '1024x1024',
            'quality' => 'auto',
            'response_format' => 'url',
        ]),
        $policy
    );

    expect($response->successful())->toBeTrue();
    expect($response->json('data.0.url'))->toBe('https://example.test/official.png');
    Http::assertSent(function ($request) {
        return $request->url() === 'https://example.test/v1/images/generations'
            && $request['model'] === 'gpt-image-2'
            && $request['quality'] === 'medium'
            && $request['resolution'] === '1k'
            && $request['size'] === '1:1';
    });
});

it('maps toapis official landscape image size to aspect ratio', function () {
    AiApiIntegration::query()->updateOrCreate(
        ['category' => AiApiIntegration::CATEGORY_IMAGE, 'is_default' => true],
        [
            'name' => 'Test ToAPIs Image Gateway',
            'provider' => 'toapis',
            'base_url' => 'https://example.test/v1',
            'api_key' => 'test-key',
            'model' => 'gpt-image-2-official',
            'endpoint_path' => '/images/generations',
            'enabled' => true,
        ]
    );

    $policy = AiGatewayModelPolicy::query()->updateOrCreate(
        ['model' => 'gpt-image-2-official'],
        [
            'provider' => 'toapis',
            'upstream_model' => 'gpt-image-2-official',
            'type' => 'image',
            'enabled' => true,
            'image_price' => 0.3,
        ]
    );

    Http::fake([
        'example.test/v1/images/generations' => Http::response([
            'id' => 'task_img_landscape',
            'object' => 'generation.task',
            'model' => 'gpt-image-2',
            'status' => 'queued',
            'progress' => 0,
        ]),
        'example.test/v1/images/generations/task_img_landscape' => Http::response([
            'id' => 'task_img_landscape',
            'object' => 'generation.task',
            'model' => 'gpt-image-2',
            'status' => 'completed',
            'progress' => 100,
            'result' => [
                'type' => 'image',
                'data' => [
                    ['url' => 'https://example.test/landscape.png'],
                ],
            ],
        ]),
    ]);

    app(AiGatewayService::class)->forwardImageGeneration(
        Request::create('/user/image-studio/generate', 'POST', [
            'prompt' => 'test prompt',
            'size' => '1536x1024',
            'quality' => 'medium',
            'response_format' => 'url',
        ]),
        $policy
    );

    Http::assertSent(function ($request) {
        return $request->url() === 'https://example.test/v1/images/generations'
            && $request['model'] === 'gpt-image-2'
            && $request['resolution'] === '1k'
            && $request['size'] === '16:9';
    });
});

it('normalizes immediately completed toapis image task responses', function () {
    AiApiIntegration::query()->updateOrCreate(
        ['category' => AiApiIntegration::CATEGORY_IMAGE, 'is_default' => true],
        [
            'name' => 'Test ToAPIs Image Gateway',
            'provider' => 'toapis',
            'base_url' => 'https://example.test/v1',
            'api_key' => 'test-key',
            'model' => 'gpt-image-2-official',
            'endpoint_path' => '/images/generations',
            'enabled' => true,
        ]
    );

    $policy = AiGatewayModelPolicy::query()->updateOrCreate(
        ['model' => 'gpt-image-2-official'],
        [
            'provider' => 'toapis',
            'upstream_model' => 'gpt-image-2-official',
            'type' => 'image',
            'enabled' => true,
            'image_price' => 0.3,
        ]
    );

    Http::fake([
        'example.test/v1/images/generations' => Http::response([
            'id' => 'task_img_done',
            'object' => 'generation.task',
            'model' => 'gpt-image-2',
            'status' => 'completed',
            'progress' => 100,
            'result' => [
                'type' => 'image',
                'data' => [
                    ['url' => 'https://example.test/done.png'],
                ],
            ],
        ]),
    ]);

    $response = app(AiGatewayService::class)->forwardImageGeneration(
        Request::create('/user/image-studio/generate', 'POST', [
            'prompt' => 'test prompt',
            'size' => '1024x1024',
            'quality' => 'medium',
            'response_format' => 'url',
        ]),
        $policy
    );

    expect($response->successful())->toBeTrue();
    expect($response->json('data.0.url'))->toBe('https://example.test/done.png');
});
