<?php

use App\Models\User;
use App\Models\UserWallet;
use App\Models\AiApiIntegration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;
use App\Http\Controllers\User\StorybookVideoController;

it('returns a separate initial state and visible asset list without future props', function () {
    $user = User::query()->create(['phone' => '139'.random_int(10000000, 99999999), 'nick_name' => 'First Frame']);
    UserWallet::query()->create(['id' => $user->id, 'balance' => 100]);
    AiApiIntegration::query()->create([
        'category' => 'chat', 'name' => 'Test Chat', 'provider' => 'openlux',
        'base_url' => 'https://frame.test/v1', 'api_key' => 'test',
        'model' => 'gpt-5.5', 'endpoint_path' => '/chat/completions', 'enabled' => true, 'is_default' => true,
    ]);
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode([
        'prompt' => '盘中摆着西兰花，小狐狸注视餐盘。',
        'visible_asset_ids' => ['broccoli', 'unknown'],
    ], JSON_UNESCAPED_UNICODE)]]]])]);
    $this->actingAs($user)->postJson('/user/animated-storybook-video/first-frame-plan', [
        'context' => '西兰花变成蛋糕',
        'assets' => [
            ['id' => 'broccoli', 'name' => '西兰花', 'kind' => '道具'],
            ['id' => 'cake', 'name' => '蛋糕', 'kind' => '道具'],
        ],
    ])->assertOk()->assertJsonPath('data.visible_asset_ids', ['broccoli'])
        ->assertJsonPath('data.prompt', '盘中摆着西兰花，小狐狸注视餐盘。');
    Http::assertSent(fn ($request) => collect($request['messages'])
        ->contains(fn ($message) => str_contains((string) ($message['content'] ?? ''), '动作发生前的第0秒状态')));
});

it('reads a local generated first frame without calling the single-thread dev server', function () {
    $relative = '/uploads/testing/local-first-frame.png';
    $path = public_path($relative);
    File::ensureDirectoryExists(dirname($path));
    File::put($path, 'local-frame-bytes');
    Http::fake();
    $method = new ReflectionMethod(StorybookVideoController::class, 'readImageBytes');
    expect($method->invoke(app(StorybookVideoController::class), 'http://127.0.0.1:8000'.$relative))->toBe('local-frame-bytes');
    Http::assertNothingSent();
    File::deleteDirectory(public_path('/uploads/testing'));
});
