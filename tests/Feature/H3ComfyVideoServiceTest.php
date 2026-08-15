<?php

use App\Services\VideoGeneration\H3ComfyVideoService;
use Illuminate\Support\Facades\Http;

it('submits an image to video job through ComfyUI', function () {
    config([
        'services.h3_comfy.base_url' => 'https://h3.example.test',
        'services.h3_pipeline.base_url' => '',
        'services.h3_pipeline.token' => '',
    ]);
    Http::fake([
        'h3.example.test/upload/image' => Http::response(['name' => 'first.png', 'subfolder' => '', 'type' => 'input'], 200),
        'h3.example.test/prompt' => Http::response(['prompt_id' => 'prompt-123', 'node_errors' => []], 200),
    ]);

    $service = app(H3ComfyVideoService::class);
    $result = $service->submitImageToVideo([
        'first_frame' => 'data:image/png;base64,'.base64_encode('png-bytes'),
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
        && data_get($request->data(), 'prompt.104.inputs.length') === 56
        && data_get($request->data(), 'prompt.9.inputs.steps') === 8);
});

it('normalizes a completed ComfyUI video history response', function () {
    config([
        'services.h3_comfy.base_url' => 'https://h3.example.test',
        'services.h3_pipeline.base_url' => '',
        'services.h3_pipeline.token' => '',
    ]);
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

it('submits H3 work to the final 1K pipeline when configured', function () {
    config([
        'services.h3_pipeline.base_url' => 'https://pipeline.example.test',
        'services.h3_pipeline.token' => 'pipeline-secret',
    ]);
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
        'model' => 'minimax-h3-1k',
    ]);

    Http::assertSent(fn ($request) => $request->url() === 'https://pipeline.example.test/v1/video/generations'
        && $request->hasHeader('Authorization', 'Bearer pipeline-secret'));
});

it('does not report H3 completion until the final 1K pipeline output is ready', function () {
    config([
        'services.h3_pipeline.base_url' => 'https://pipeline.example.test',
        'services.h3_pipeline.token' => 'pipeline-secret',
    ]);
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
