<?php

use App\Models\ImageGenerationTask;
use App\Models\User;
use Illuminate\Support\Str;

it('refreshes a saved image result without submitting another generation request', function () {
    $user = User::query()->create([
        'phone' => '137'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT),
        'nick_name' => 'Image Result User',
    ]);
    $requestId = (string) Str::uuid();

    ImageGenerationTask::query()->create([
        'public_id' => $requestId,
        'user_id' => $user->id,
        'status' => 'completed',
        'model' => 'gpt-image-2',
        'prompt_hash' => hash('sha256', 'test prompt'),
        'images' => [['url' => 'https://images.example.test/shot-3.png']],
        'gateway_request_id' => 'gw_test_shot_3',
        'billed_amount' => 0.3,
    ]);

    $this->actingAs($user, 'web')
        ->getJson("/user/image-studio/results/{$requestId}")
        ->assertOk()
        ->assertJsonPath('code', 200)
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.images.0.url', 'https://images.example.test/shot-3.png')
        ->assertJsonPath('data.request_id', 'gw_test_shot_3');
});

it('returns absolute URLs for locally stored generated images', function () {
    $user = User::query()->create([
        'phone' => '136'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT),
        'nick_name' => 'Local Image User',
    ]);
    $requestId = (string) Str::uuid();

    ImageGenerationTask::query()->create([
        'public_id' => $requestId,
        'user_id' => $user->id,
        'status' => 'completed',
        'model' => 'gpt-image-2-official',
        'prompt_hash' => hash('sha256', 'local prompt'),
        'images' => [['url' => '/uploads/generated-images/20260816/example.png']],
    ]);

    $this->actingAs($user, 'web')
        ->getJson("/user/image-studio/results/{$requestId}")
        ->assertOk()
        ->assertJsonPath('data.images.0.url', 'http://127.0.0.1:8000/uploads/generated-images/20260816/example.png')
        ->assertJsonPath('data.images.0.path', '/uploads/generated-images/20260816/example.png');
});

it('does not expose another users image task', function () {
    $owner = User::query()->create([
        'phone' => '138'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT),
        'nick_name' => 'Image Owner',
    ]);
    $viewer = User::query()->create([
        'phone' => '139'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT),
        'nick_name' => 'Image Viewer',
    ]);
    $requestId = (string) Str::uuid();

    ImageGenerationTask::query()->create([
        'public_id' => $requestId,
        'user_id' => $owner->id,
        'status' => 'uncertain',
        'model' => 'gpt-image-2',
        'prompt_hash' => hash('sha256', 'private prompt'),
    ]);

    $this->actingAs($viewer, 'web')
        ->getJson("/user/image-studio/results/{$requestId}")
        ->assertNotFound();
});
