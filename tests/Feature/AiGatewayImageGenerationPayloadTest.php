<?php

use App\Models\AiApiIntegration;
use App\Models\AiGatewayModelPolicy;
use App\Services\AiGateway\AiGatewayService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

it('routes gpt image 2 through its matching yunwu integration when another image provider is default', function () {
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_IMAGE,
        'name' => 'Default ToAPIs Image Gateway',
        'provider' => 'toapis',
        'base_url' => 'https://toapis.example.test/v1',
        'api_key' => 'toapis-test-key',
        'model' => 'gpt-image-2-official',
        'endpoint_path' => '/images/generations',
        'enabled' => true,
        'is_default' => true,
    ]);

    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_IMAGE,
        'name' => 'Yunwu GPT Image 2',
        'provider' => 'yunwu',
        'base_url' => 'https://yunwu.example.test/v1',
        'api_key' => 'yunwu-test-key',
        'model' => 'gpt-image-2',
        'endpoint_path' => '/images/generations',
        'enabled' => true,
        'is_default' => false,
    ]);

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
        'yunwu.example.test/*' => Http::response([
            'data' => [
                ['url' => 'https://yunwu.example.test/image.png'],
            ],
        ]),
    ]);

    $response = app(AiGatewayService::class)->forwardImageGeneration(
        Request::create('/user/image-studio/generate', 'POST', [
            'prompt' => 'clear children animation storybook character',
            'size' => '1536x1024',
            'quality' => 'auto',
            'response_format' => 'url',
        ]),
        $policy
    );

    expect($response->successful())->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://yunwu.example.test/v1/images/generations'
        && $request['model'] === 'gpt-image-2');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'toapis.example.test'));
});

it('sends the prepared current-shot character reference as a compatible image field', function () {
    AiApiIntegration::query()->updateOrCreate(
        ['category' => AiApiIntegration::CATEGORY_IMAGE, 'is_default' => true],
        [
            'name' => 'Yunwu Image Edit Gateway',
            'provider' => 'yunwu',
            'base_url' => 'https://yunwu.example.test/v1',
            'api_key' => 'yunwu-test-key',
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
        'yunwu.example.test/*' => Http::response(['data' => [['url' => 'https://example.test/result.png']]], 200),
    ]);

    $request = Request::create('/user/image-studio/generate', 'POST', [
        'prompt' => 'Create a new scene with only the referenced shot characters.',
        'size' => '1536x1024',
        'response_format' => 'url',
    ]);
    // Validation reads and caches the original empty upload bag before the controller
    // prepares its generated character reference file.
    $request->allFiles();
    $request->files->set('image', UploadedFile::fake()->createWithContent('shot-characters.png', 'combined-reference'));

    $response = app(AiGatewayService::class)->forwardImageEdit($request, $policy);

    expect($response->successful())->toBeTrue();
    Http::assertSent(function ($request) {
        $body = $request->body();

        return $request->url() === 'https://yunwu.example.test/v1/images/edits'
            && str_starts_with((string) $request->header('Content-Type')[0], 'multipart/form-data; boundary=')
            && substr_count($body, 'name="image"') === 1
            && ! str_contains($body, 'name="image[]"')
            && str_contains($body, 'shot-characters.png');
    });
});

it('uploads references then sends youkou image edits as a json images array', function () {
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_IMAGE,
        'name' => 'Youkou GPT Image 2',
        'provider' => 'youkou',
        'base_url' => 'https://youkou.example.test/v1',
        'api_key' => 'youkou-test-key',
        'model' => 'gpt-image-2',
        'endpoint_path' => '/images/generations',
        'enabled' => true,
        'is_default' => true,
    ]);

    $policy = AiGatewayModelPolicy::query()->updateOrCreate(
        ['model' => 'gpt-image-2-youkou'],
        [
            'provider' => 'youkou',
            'upstream_model' => 'gpt-image-2',
            'type' => 'image',
            'enabled' => true,
            'image_price' => 0.3,
        ]
    );

    Http::fake([
        'youkou.example.test/v1/media/uploads' => Http::response(['url' => 'https://cdn.youkou.test/reference.png']),
        'youkou.example.test/v1/images/edits' => Http::response(['data' => [['url' => 'https://cdn.youkou.test/result.png']]]),
    ]);

    $request = Request::create('/user/image-studio/generate', 'POST', [
        'prompt' => 'Keep the referenced character and change only the pose.',
        'size' => '1536x1024',
        'response_format' => 'url',
    ]);
    $request->files->set('image', UploadedFile::fake()->createWithContent('fox.png', 'reference-image'));

    $response = app(AiGatewayService::class)->forwardImageEdit($request, $policy);

    expect($response->successful())->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://youkou.example.test/v1/media/uploads'
        && str_starts_with((string) $request->header('Content-Type')[0], 'multipart/form-data; boundary='));
    Http::assertSent(fn ($request) => $request->url() === 'https://youkou.example.test/v1/images/edits'
        && $request['model'] === 'gpt-image-2'
        && $request['images'] === ['https://cdn.youkou.test/reference.png']);
});

it('uses toapis only after yunwu definitively rejects gpt image 2', function () {
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_IMAGE,
        'name' => 'Default ToAPIs Image Gateway',
        'provider' => 'toapis',
        'base_url' => 'https://toapis.example.test/v1',
        'api_key' => 'toapis-test-key',
        'model' => 'gpt-image-2-official',
        'endpoint_path' => '/images/generations',
        'enabled' => true,
        'is_default' => true,
    ]);

    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_IMAGE,
        'name' => 'Yunwu GPT Image 2',
        'provider' => 'yunwu',
        'base_url' => 'https://yunwu.example.test/v1',
        'api_key' => 'yunwu-test-key',
        'model' => 'gpt-image-2',
        'endpoint_path' => '/images/generations',
        'enabled' => true,
        'is_default' => false,
    ]);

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
        'yunwu.example.test/*' => Http::response(['error' => ['message' => 'Unknown model']], 400),
        'toapis.example.test/*' => Http::response([
            'data' => [['url' => 'https://toapis.example.test/fallback.png']],
        ], 200),
    ]);

    $response = app(AiGatewayService::class)->forwardImageGeneration(
        Request::create('/user/image-studio/generate', 'POST', [
            'prompt' => 'clear children animation storybook character',
            'size' => '1536x1024',
            'quality' => 'auto',
            'response_format' => 'url',
        ]),
        $policy
    );

    expect($response->successful())->toBeTrue()
        ->and($response->json('data.0.url'))->toBe('https://toapis.example.test/fallback.png');
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request->url() === 'https://toapis.example.test/v1/images/generations'
        && $request['model'] === 'gpt-image-2'
        && $request['quality'] === 'medium');
    Http::assertNotSent(fn ($request) => $request['model'] === 'gpt-image-2-c');
});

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

it('omits unsupported style fields from gpt image 2 generation requests', function () {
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
        'example.test/*' => Http::response(['data' => [['url' => 'https://example.test/image.png']]]),
    ]);

    app(AiGatewayService::class)->forwardImageGeneration(
        Request::create('/user/image-studio/generate', 'POST', [
            'prompt' => 'test prompt',
            'size' => '1536x1024',
            'quality' => 'medium',
            'style' => 'vivid',
            'background' => 'transparent',
            'response_format' => 'url',
        ]),
        $policy
    );

    Http::assertSent(function ($request) {
        return $request->url() === 'https://example.test/v1/images/generations'
            && $request['model'] === 'gpt-image-2'
            && ! array_key_exists('style', $request->data())
            && ! array_key_exists('background', $request->data());
    });
});

it('returns the primary error when image gateway rejects gpt image 2', function () {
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
        'example.test/*' => Http::response(['error' => ['message' => 'Unknown model: gpt-image-2']], 400),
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
    Http::assertSentCount(1);
    Http::assertNotSent(fn ($request) => $request['model'] === 'gpt-image-2-c');
});

it('does not retry ambiguous image failures that may still complete upstream', function () {
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_IMAGE,
        'name' => 'ToAPIs Safety Fallback',
        'provider' => 'toapis',
        'base_url' => 'https://toapis.example.test/v1',
        'api_key' => 'toapis-test-key',
        'model' => 'gpt-image-2-official',
        'endpoint_path' => '/images/generations',
        'enabled' => true,
        'is_default' => false,
    ]);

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
        'example.test/*' => Http::response(['error' => ['message' => 'Service busy']], 500),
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
    Http::assertSentCount(1);
    expect(Http::recorded()[0][0]['model'])->toBe('gpt-image-2');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'toapis.example.test'));
});

it('submits only one gpt image 2 request when image generation fails', function () {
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
        'example.test/*' => Http::response(['error' => ['message' => 'Unknown model: gpt-image-2']], 400),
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
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->url() === 'https://example.test/v1/images/generations'
        && $request['model'] === 'gpt-image-2'
        && $request['response_format'] === 'url');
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

it('does not route image requests through the removed apikey fun provider', function () {
    AiApiIntegration::query()->updateOrCreate(
        ['category' => AiApiIntegration::CATEGORY_IMAGE, 'is_default' => true],
        [
            'name' => 'Test ToAPIs Image Gateway',
            'provider' => 'toapis',
            'base_url' => 'https://toapis.example.test/v1',
            'api_key' => 'toapis-test-key',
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
        'toapis.example.test/*' => Http::response(['error' => ['message' => 'model unavailable']], 429),
        'api.apikey.fun/v1/images/generations' => Http::response([
            'data' => [['url' => 'https://api.apikey.fun/fallback.png']],
        ]),
    ]);

    $response = app(AiGatewayService::class)->forwardImageGeneration(
        Request::create('/user/image-studio/generate', 'POST', [
            'prompt' => 'storybook fox at the dinner table',
            'size' => '1536x1024',
            'quality' => 'medium',
            'response_format' => 'url',
        ]),
        $policy
    );

    expect($response->successful())->toBeFalse();
    Http::assertSent(fn ($request) => $request->url() === 'https://toapis.example.test/v1/images/generations');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.apikey.fun'));
});

it('routes the official 3 image alias only through youkou', function () {
    $toapis = AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_IMAGE, 'name' => 'ToAPIs', 'provider' => 'toapis',
        'base_url' => 'https://toapis.example.test/v1', 'api_key' => 'toapis-key',
        'model' => 'gpt-image-2', 'endpoint_path' => '/images/generations', 'enabled' => true, 'is_default' => true,
    ]);
    $toapis->models()->create(['model' => 'gpt-image-2', 'upstream_model' => 'gpt-image-2', 'enabled' => true]);
    $youkou = AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_IMAGE, 'name' => 'Youkou', 'provider' => 'youkou',
        'base_url' => 'https://youkou.example.test/v1', 'api_key' => 'youkou-key',
        'model' => 'gpt-image-2', 'endpoint_path' => '/images/generations', 'enabled' => true, 'is_default' => false,
    ]);
    $youkou->models()->create(['model' => 'gpt-image-2', 'upstream_model' => 'gpt-image-2', 'enabled' => true]);
    $policy = AiGatewayModelPolicy::query()->create([
        'model' => 'gpt-image-2-youkou', 'provider' => 'youkou', 'upstream_model' => 'gpt-image-2',
        'type' => 'image', 'enabled' => true, 'image_price' => 0.3,
    ]);
    Http::fake([
        'youkou.example.test/*' => Http::response(['data' => [['url' => 'https://cdn.example.test/image.png']]], 200),
        '*' => Http::response(['error' => ['message' => 'wrong provider']], 500),
    ]);

    $response = app(AiGatewayService::class)->forwardImageGeneration(
        Request::create('/user/image-studio/generate', 'POST', ['prompt' => 'storybook fox', 'size' => '1024x1024']),
        $policy
    );

    expect($response->successful())->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://youkou.example.test/v1/images/generations'
        && $request['model'] === 'gpt-image-2');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'toapis.example.test'));
});
