<?php

use App\Models\User;
use App\Models\VideoUpscaleTask;
use App\Jobs\RunVideoUpscale;
use App\Services\VideoGeneration\LocalVideoUpscaleService;
use Illuminate\Support\Facades\Queue;

it('exposes a validated local storyboard upscale endpoint', function () {
    $user = User::query()->create([
        'phone' => '13900123458',
        'nick_name' => 'Local Upscale User',
    ]);

    $this->actingAs($user)
        ->postJson('/user/animated-storybook-video/shot-upscale', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['video_url']);
});

it('uses the existing video reader for local upscale input', function () {
    $source = file_get_contents((new ReflectionClass(LocalVideoUpscaleService::class))->getFileName());

    expect($source)->not->toContain('readAnimatedVideoBytes(')
        ->and($source)->toContain("File::put(\$input, \$this->readVideoBytes(")
        ->and($source)->toContain("mb_convert_encoding(\$value, 'UTF-8', 'GB18030')");
});

it('returns valid json when an earlier task contains invalid windows encoded errors', function () {
    $user = User::query()->create(['phone' => '13900123461', 'nick_name' => 'Encoding User']);
    $task = VideoUpscaleTask::query()->create([
        'public_id' => (string) Illuminate\Support\Str::uuid(),
        'user_id' => $user->id,
        'source_url' => '/uploads/videos/source.mp4',
        'target_resolution' => '1K',
        'status' => 'failed',
        'error_message' => "Video2X failed: \xCB\xF9\xD4\xDA\xCE\xBB\xD6\xC3",
    ]);

    $this->actingAs($user)->getJson('/user/animated-storybook-video/shot-upscale/'.$task->public_id)
        ->assertOk()->assertJsonPath('data.error_message', 'Video2X failed: 所在位置');
});

it('persists and returns an asynchronous local upscale task', function () {
    Queue::fake();
    $user = User::query()->create(['phone' => '13900123459', 'nick_name' => 'Async Upscale User']);

    $taskId = $this->actingAs($user)->postJson('/user/animated-storybook-video/shot-upscale', [
        'video_url' => '/uploads/videos/source.mp4',
    ])->assertOk()->assertJsonPath('data.status', 'queued')
        ->assertJsonPath('data.target_resolution', '1K')->json('data.task_id');

    expect($taskId)->not->toBeEmpty();
    Queue::assertPushed(RunVideoUpscale::class);
    $this->getJson('/user/animated-storybook-video/shot-upscale/'.$taskId)
        ->assertOk()->assertJsonPath('data.task_id', $taskId)->assertJsonPath('data.status', 'queued');
    $this->actingAs(User::query()->create(['phone' => '13900123460', 'nick_name' => 'Other User']))
        ->getJson('/user/animated-storybook-video/shot-upscale/'.$taskId)->assertNotFound();

    $this->actingAs($user)->postJson('/user/animated-storybook-video/shot-upscale', [
        'video_url' => '/uploads/videos/source.mp4',
        'target_resolution' => '2K',
    ])->assertOk()->assertJsonPath('data.target_resolution', '2K');

    $this->postJson('/user/animated-storybook-video/shot-upscale', [
        'video_url' => '/uploads/videos/source.mp4',
        'target_resolution' => '4K',
    ])->assertStatus(422)->assertJsonValidationErrors(['target_resolution']);
});
