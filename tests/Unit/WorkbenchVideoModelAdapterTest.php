<?php

use App\Services\VideoGeneration\WorkbenchVideoModelAdapter;

it('builds a submit request from workbench video model mapping', function () {
    $adapter = new WorkbenchVideoModelAdapter();

    $config = $adapter->normalizeConfig([
        'provider' => 'custom',
        'base_url' => 'https://video.example.com/v1/',
        'api_key' => 'secret-key',
        'model' => 'seedance-test',
        'submit_path' => '/video/tasks',
        'query_path' => '/video/tasks/{task_id}',
        'image_field' => 'first_frame_image',
        'image_transport' => 'url',
        'task_id_path' => 'data.task.id',
        'status_path' => 'data.task.status',
        'video_url_path' => 'data.task.output.video_url',
        'error_path' => 'data.task.error.message',
        'extra_payload_json' => '{"watermark":false,"camera_fixed":true,"audio":true}',
    ], 'fallback-model');

    $request = $adapter->buildSubmitRequest($config, [
        'prompt' => 'keep the exact first frame',
        'first_frame_url' => 'https://cdn.example.com/fox.png',
        'aspect_ratio' => '16:9',
        'duration' => 5,
        'resolution' => '720p',
        'audio' => false,
    ], fn (string $source, string $transport) => $source.'?transport='.$transport);

    expect($request['url'])->toBe('https://video.example.com/v1/video/tasks')
        ->and($request['api_key'])->toBe('secret-key')
        ->and($request['payload']['model'])->toBe('seedance-test')
        ->and($request['payload']['first_frame_image'])->toBe('https://cdn.example.com/fox.png?transport=url')
        ->and($request['payload']['aspect_ratio'])->toBe('16:9')
        ->and($request['payload']['audio'])->toBeFalse()
        ->and($request['payload']['watermark'])->toBeFalse()
        ->and($request['payload']['camera_fixed'])->toBeTrue();
});

it('extracts task status fields from configured response paths', function () {
    $adapter = new WorkbenchVideoModelAdapter();
    $config = $adapter->normalizeConfig([
        'provider' => 'custom',
        'base_url' => 'https://video.example.com/v1',
        'api_key' => 'secret-key',
        'model' => 'seedance-test',
        'query_path' => '/video/tasks/{task_id}',
        'task_id_path' => 'data.task.id',
        'status_path' => 'data.task.status',
        'video_url_path' => 'data.task.output.video_url',
        'progress_path' => 'data.task.progress',
        'error_path' => 'data.task.error.message',
    ], 'fallback-model');

    $submitTaskId = $adapter->extractTaskId([
        'data' => [
            'task' => [
                'id' => 'task-123',
            ],
        ],
    ], $config);

    $status = $adapter->normalizeTask([
        'data' => [
            'task' => [
                'id' => 'task-123',
                'status' => 'succeeded',
                'progress' => 100,
                'output' => [
                    'video_url' => 'https://cdn.example.com/fox.mp4',
                ],
            ],
        ],
    ], $config);

    expect($submitTaskId)->toBe('task-123')
        ->and($status['status'])->toBe('completed')
        ->and($status['progress'])->toBe(100)
        ->and($status['video_url'])->toBe('https://cdn.example.com/fox.mp4')
        ->and($status['error'])->toBe('');
});

it('builds apiz task payload and post status request', function () {
    $adapter = new WorkbenchVideoModelAdapter();

    $config = $adapter->normalizeConfig([
        'provider' => 'apiz',
        'base_url' => 'https://api.apiz.ai',
        'api_key' => 'secret-key',
        'model' => 'wan/v2.6/image-to-video/flash',
        'submit_path' => '/api/v3/tasks/create',
        'query_path' => '/api/v3/tasks/query',
        'image_field' => 'image_url',
        'image_transport' => 'upload_to_apiz',
        'task_id_path' => 'task_id',
        'status_path' => 'status',
        'video_url_path' => 'result.video_url',
        'error_path' => 'error',
    ], 'fallback-model');

    $request = $adapter->buildSubmitRequest($config, [
        'prompt' => 'gentle blink and breathing motion',
        'first_frame_url' => '/uploads/images/fox.png',
        'aspect_ratio' => '16:9',
        'duration' => 5,
        'resolution' => '720p',
        'audio' => false,
    ], fn (string $source, string $transport) => 'https://cdn.apiz.ai/fox.png?transport='.$transport);

    expect($request['url'])->toBe('https://api.apiz.ai/api/v3/tasks/create')
        ->and($request['payload']['model'])->toBe('wan/v2.6/image-to-video/flash')
        ->and($request['payload']['params']['prompt'])->toBe('gentle blink and breathing motion')
        ->and($request['payload']['params']['image_url'])->toBe('https://cdn.apiz.ai/fox.png?transport=upload_to_apiz')
        ->and($request['payload']['params']['audio'])->toBeFalse()
        ->and($request['payload']['channel'])->toBeNull()
        ->and($request['payload']['callback_url'])->toBeNull();

    $status = $adapter->buildStatusRequest($config, 'task-123');

    expect($status['url'])->toBe('https://api.apiz.ai/api/v3/tasks/query')
        ->and($status['method'])->toBe('post')
        ->and($status['payload'])->toBe(['task_id' => 'task-123']);
});

it('builds youkou multi reference video payload in picture order', function () {
    $adapter = new WorkbenchVideoModelAdapter();
    $config = $adapter->normalizeConfig([
        'provider' => 'youkou',
        'base_url' => 'https://youkou.cc/v1',
        'api_key' => 'secret-key',
        'model' => 'hailuo-h3-cankaosheng-fast',
        'submit_path' => '/videos',
        'query_path' => '/videos/{task_id}',
        'image_field' => 'images',
        'image_transport' => 'url',
    ], 'fallback-model');

    $request = $adapter->buildSubmitRequest($config, [
        'prompt' => 'strictly follow Picture 1 and Picture 2',
        'first_frame_url' => 'https://cdn.example.com/first.png',
        'reference_images' => ['https://cdn.example.com/first.png', 'https://cdn.example.com/scene.png'],
        'aspect_ratio' => '16:9',
        'duration' => 9,
        'resolution' => '720p',
        'audio' => false,
    ], fn (string $source, string $transport) => $source.'?transport='.$transport);

    expect($request['url'])->toBe('https://youkou.cc/v1/videos')
        ->and($request['payload']['images'])->toBe([
            'https://cdn.example.com/first.png?transport=url',
            'https://cdn.example.com/scene.png?transport=url',
        ])
        ->and($request['payload']['duration'])->toBe(9)
        ->and($request['payload']['ratio'])->toBe('16:9')
        ->and($request['payload'])->not->toHaveKey('aspect_ratio')
        ->and($request['payload']['videos'])->toBe([])
        ->and($request['payload']['audios'])->toBe([])
        ->and($request['payload'])->not->toHaveKey('audio');
});

it('extracts the authenticated content endpoint from a completed youkou video task', function () {
    $adapter = new WorkbenchVideoModelAdapter();
    $config = $adapter->normalizeConfig([
        'provider' => 'youkou',
        'base_url' => 'https://youkou.cc/v1',
        'api_key' => 'secret-key',
        'model' => 'seedance2.0特惠版',
        'query_path' => '/videos/{task_id}',
    ], 'fallback-model');

    $task = $adapter->normalizeTask([
        'id' => 'task-123',
        'status' => 'completed',
        'progress' => 100,
        'content_url' => 'https://youkou.cc/v1/videos/task-123/content',
        'metadata' => [
            'url' => 'https://youkou.cc/v1/videos/task-123/content',
        ],
    ], $config);

    expect($task['status'])->toBe('completed')
        ->and($task['video_url'])->toBe('https://youkou.cc/v1/videos/task-123/content');
});
