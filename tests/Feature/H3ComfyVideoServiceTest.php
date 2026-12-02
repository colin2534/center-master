<?php

use App\Services\VideoGeneration\H3ComfyVideoService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;

it('submits an image to video job through ComfyUI', function () {
    config([
        'services.h3_comfy.base_url' => 'https://h3.example.test',
        'services.h3_comfy.input_path' => storage_path('framework/testing/h3-input'),
        'services.h3_pipeline.base_url' => '',
        'services.h3_pipeline.token' => '',
    ]);
    configureAiCategoryForTest('video_local');
    Http::fake([
        'h3.example.test/upload/image' => Http::response(['name' => 'first.png', 'subfolder' => '', 'type' => 'input'], 200),
        'h3.example.test/prompt' => Http::response(['prompt_id' => 'prompt-123', 'node_errors' => []], 200),
    ]);

    $service = app(H3ComfyVideoService::class);
    $result = $service->submitImageToVideo([
        'first_frame' => 'data:image/png;base64,'.base64_encode('png-bytes'),
        'reference_audios' => ['data:audio/mpeg;base64,'.base64_encode('mp3-bytes')],
        'prompt' => 'A little fox smiles and blinks.',
        'width' => 736,
        'height' => 416,
        'duration' => 2,
        'steps' => 8,
        'seed' => 123,
        'filename_prefix' => 'video/test_h3',
    ]);

    expect($result)->toMatchArray([
        'task_id' => 'prompt-123',
        'status' => 'queued',
        'progress' => 0,
    ]);

    Http::assertSent(fn ($request) => $request->url() === 'https://h3.example.test/upload/image'
        && $request->method() === 'POST');
    Http::assertSent(fn ($request) => $request->url() === 'https://h3.example.test/prompt'
        && $request->method() === 'POST'
        && data_get($request->data(), 'prompt.104.inputs.first_frame') === ['1', 0]
        && data_get($request->data(), 'prompt.501.class_type') === 'MiniMaxH3AddGuide'
        && data_get($request->data(), 'prompt.91.inputs.audio') === ['23', 0]
        && data_get($request->data(), 'prompt.104.inputs.length') === 56
        && data_get($request->data(), 'prompt.9.inputs.steps') === 8
        && data_get($request->data(), 'prompt.128.inputs.lora_name') === 'minimax_h3_turbo_4step_ema_ckpt850_pruned_comfyui.safetensors'
        && data_get($request->data(), 'prompt.129.inputs.shift_video') === 12.0
        && data_get($request->data(), 'prompt.129.inputs.shift_audio') === 5.0
        && data_get($request->data(), 'prompt.125.inputs.tiny_vae') === 'taeh3.safetensors'
        && data_get($request->data(), 'prompt.9.inputs.model') === ['125', 0]);
    File::deleteDirectory(storage_path('framework/testing/h3-input'));
});

it('normalizes a completed ComfyUI video history response', function () {
    config([
        'services.h3_comfy.base_url' => 'https://h3.example.test',
        'services.h3_pipeline.base_url' => '',
        'services.h3_pipeline.token' => '',
    ]);
    configureAiCategoryForTest('video_local');
    Http::fake([
        'h3.example.test/history/prompt-123' => Http::response([
            'prompt-123' => [
                'outputs' => [
                    '92' => [
                        'images' => [[
                            'filename' => 'h3_result.mp4',
                            'subfolder' => 'video',
                            'type' => 'output',
                        ]],
                    ],
                ],
            ],
        ], 200),
    ]);

    $service = app(H3ComfyVideoService::class);
    $result = $service->status('prompt-123');

    expect($result['status'])->toBe('completed')
        ->and($result['progress'])->toBe(100)
        ->and($result['video_url'])->toBe('https://h3.example.test/view?filename=h3_result.mp4&subfolder=video&type=output');
});

it('submits first frame and shot audio directly to local ComfyUI reference workflow', function () {
    config([
        'services.h3_comfy.base_url' => 'http://127.0.0.1:8188',
        'services.h3_pipeline.base_url' => '',
        'services.h3_pipeline.token' => '',
    ]);
    configureAiCategoryForTest('video_local');
    Http::fake([
        '127.0.0.1:8188/upload/image' => Http::response(['name' => 'reference.bin'], 200),
        '127.0.0.1:8188/prompt' => Http::response(['prompt_id' => 'local-reference-123', 'node_errors' => []], 200),
    ]);

    $imagePath = public_path('uploads/testing/local-shot.png');
    $audioPath = public_path('uploads/testing/local-shot.mp3');
    File::ensureDirectoryExists(dirname($audioPath));
    File::put($imagePath, 'png-bytes');
    File::put($audioPath, 'mp3-bytes');

    $result = app(H3ComfyVideoService::class)->submitReferenceToVideo([
        'reference_images' => ['/uploads/testing/local-shot.png', 'data:image/png;base64,'.base64_encode('second-image')],
        'reference_audios' => ['/uploads/testing/local-shot.mp3'],
        'prompt' => 'The little fox speaks with matching mouth movement.',
        'width' => 736,
        'height' => 416,
        'duration' => 6,
        'steps' => 8,
        'seed' => 123,
    ]);

    expect($result['task_id'])->toBe('local-reference-123');
    Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:8188/prompt'
        && data_get($request->data(), 'prompt.104.class_type') === 'MiniMaxH3ReferenceToVideo'
        && ($request['prompt']['104']['inputs']['ref_images.ref_image_0'] ?? null) === ['201', 0]
        && ($request['prompt']['104']['inputs']['ref_images.ref_image_1'] ?? null) === ['202', 0]
        && !isset($request['prompt']['104']['inputs']['ref_images'])
        && data_get($request->data(), 'prompt.128.class_type') === 'LoraLoaderModelOnly'
        && data_get($request->data(), 'prompt.9.inputs.scheduler') === 'simple'
        && data_get($request->data(), 'prompt.104.inputs.ref_image_size') === 'match'
        && data_get($request->data(), 'prompt.104.inputs.length') === 158);
    File::deleteDirectory(public_path('uploads/testing'));
});

it('submits H3 work to the final 2K pipeline when configured', function () {
    config([
        'services.h3_pipeline.base_url' => 'https://pipeline.example.test',
        'services.h3_pipeline.token' => 'pipeline-secret',
    ]);
    configureAiCategoryForTest('video_local');
    Http::fake([
        'pipeline.example.test/v1/video/generations' => Http::response([
            'task_id' => 'pipeline-123',
            'status' => 'queued',
            'progress' => 0,
        ], 200),
    ]);

    $result = app(H3ComfyVideoService::class)->submitImageToVideo([
        'first_frame' => 'data:image/png;base64,'.base64_encode('png-bytes'),
        'prompt' => 'The character turns and smiles.',
        'width' => 416,
        'height' => 736,
        'duration' => 5,
        'steps' => 8,
        'seed' => 123,
    ]);

    expect($result)->toMatchArray([
        'task_id' => 'pipeline-123',
        'status' => 'queued',
        'progress' => 0,
        'model' => 'minimax-h3-2k',
    ]);

    Http::assertSent(fn ($request) => $request->url() === 'https://pipeline.example.test/v1/video/generations'
        && $request->hasHeader('Authorization', 'Bearer pipeline-secret'));
});

it('does not report H3 completion until the final 2K pipeline output is ready', function () {
    config([
        'services.h3_pipeline.base_url' => 'https://pipeline.example.test',
        'services.h3_pipeline.token' => 'pipeline-secret',
    ]);
    configureAiCategoryForTest('video_local');
    Http::fake([
        'pipeline.example.test/v1/video/generations/pipeline-123' => Http::response([
            'task_id' => 'pipeline-123',
            'status' => 'upscaling',
            'progress' => 76,
            'stage' => '1K upscaling',
        ], 200),
    ]);

    $result = app(H3ComfyVideoService::class)->status('pipeline-123');

    expect($result)->toMatchArray([
        'status' => 'processing',
        'progress' => 76,
        'video_url' => '',
        'raw_status' => 'upscaling',
    ]);
});
