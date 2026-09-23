<?php

use App\Http\Controllers\User\ImageStudioController;
use App\Models\AiApiIntegration;
use App\Models\AiGatewayModelPolicy;
use App\Services\AiGateway\AiGatewayService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

it('preserves character scene and prop reference order in multipart edits', function () {
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_IMAGE, 'name' => 'References',
        'provider' => 'toapis', 'base_url' => 'https://references.test/v1',
        'api_key' => 'test', 'model' => 'gpt-image-2-official',
        'endpoint_path' => '/images/generations', 'enabled' => true, 'is_default' => true,
    ]);
    $policy = AiGatewayModelPolicy::query()->updateOrCreate(['model' => 'gpt-image-2-official'], [
        'provider' => 'toapis', 'upstream_model' => 'gpt-image-2-official',
        'type' => 'image', 'enabled' => true, 'image_price' => 0.3,
    ]);
    Http::fake(['*' => Http::response(['data' => []])]);
    $request = Request::create('/', 'POST', ['prompt' => 'A single first frame']);
    $request->allFiles();
    $request->files->set('image', array_map(
        fn ($name) => UploadedFile::fake()->createWithContent($name.'.png', $name.'-bytes'),
        ['character', 'scene', 'prop']
    ));
    app(AiGatewayService::class)->forwardImageEdit($request, $policy);
    Http::assertSent(function ($request) {
        $body = $request->body();
        return str_ends_with($request->url(), '/images/edits')
            && ! str_contains($body, 'gpt-image-2-official')
            && str_contains($body, 'gpt-image-2')
            && substr_count($body, 'name="image[]"') === 3
            && strpos($body, 'character-bytes') < strpos($body, 'scene-bytes')
            && strpos($body, 'scene-bytes') < strpos($body, 'prop-bytes');
    });
});

it('reads uploaded reference data URLs without a network download', function () {
    Http::fake();
    $file = UploadedFile::fake()->image('asset.png', 8, 8);
    $bytes = file_get_contents($file->getRealPath());
    $method = new ReflectionMethod(ImageStudioController::class, 'readGeneratedImageBytes');
    expect($method->invoke(app(ImageStudioController::class), 'data:image/png;base64,'.base64_encode($bytes)))->toBe($bytes);
    Http::assertNothingSent();
});
