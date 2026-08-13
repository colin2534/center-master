<?php

use App\Services\VideoGeneration\H3ComfyVideoService;
use Illuminate\Support\Facades\Http;

it('submits an image to video job through ComfyUI', function () {
    config(['services.h3_comfy.base_url' => 'https://h3.example.test']);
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
    config(['services.h3_comfy.base_url' => 'https://h3.example.test']);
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
