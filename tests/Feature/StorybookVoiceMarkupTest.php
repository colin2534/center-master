<?php

use App\Http\Controllers\User\StorybookVideoController;
use App\Models\AiApiIntegration;
use App\Models\User;
use App\Models\UserWallet;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

it('keeps shot emotion while preparing storybook media', function () {
    $image = imagecreatetruecolor(160, 90);
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    $workDir = storage_path('framework/testing/storybook-emotion-payload');
    File::ensureDirectoryExists($workDir);
    $method = new ReflectionMethod(StorybookVideoController::class, 'prepareImages');
    $method->setAccessible(true);
    $shots = $method->invoke(app(StorybookVideoController::class), [[
        'kind' => 'story',
        'image_url' => 'data:image/png;base64,'.base64_encode($bytes),
        'english' => 'I found it!',
        'chinese' => '我找到了！',
        'emotion' => '惊喜、开心',
        'duration' => 4,
    ]], $workDir, '16:9');

    expect($shots[0]['emotion'])->toBe('惊喜、开心');
    File::deleteDirectory($workDir);
});

it('sends emotion-aware text to fish audio for each storybook shot', function () {
    config([
        'voice_clone.api_key' => 'test-key',
        'voice_clone.base_url' => 'https://voice.example.test',
        'voice_clone.tts_path' => '/v1/tts',
        'voice_clone.tts_model' => 's2-pro',
    ]);
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_AUDIO,
        'name' => 'Test Fish Audio',
        'provider' => 'fish_audio',
        'base_url' => 'https://voice.example.test',
        'api_key' => 'test-key',
        'model' => 's2-pro',
        'endpoint_path' => '/v1/tts',
        'enabled' => true,
        'is_default' => true,
    ]);
    Http::fake([
        'voice.example.test/*' => Http::response('mp3-bytes', 200, ['Content-Type' => 'audio/mpeg']),
    ]);

    $user = User::query()->create([
        'phone' => '13900123456',
        'nick_name' => 'Voice Markup User',
    ]);
    UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
    $workDir = storage_path('framework/testing/storybook-voice-markup');
    File::ensureDirectoryExists($workDir);

    $method = new ReflectionMethod(StorybookVideoController::class, 'synthesizeShotAudios');
    $method->setAccessible(true);
    $files = $method->invoke(app(StorybookVideoController::class), [[
        'index' => 1,
        'kind' => 'story',
        'english' => 'I found it!',
        'emotion' => '惊喜、开心',
    ]], 'voice-test', $workDir, (int) $user->id);

    expect($files)->toHaveCount(1)
        ->and(File::exists($files[0]))->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://voice.example.test/v1/tts'
        && $request['text'] === '[excited] I found it!');

    File::deleteDirectory($workDir);
});

it('creates one reusable storybook shot audio before local H3 generation', function () {
    config([
        'voice_clone.api_key' => 'test-key',
        'voice_clone.base_url' => 'https://voice.example.test',
        'voice_clone.tts_path' => '/v1/tts',
        'voice_clone.tts_model' => 's2-pro',
    ]);
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_AUDIO,
        'name' => 'Test Fish Audio',
        'provider' => 'fish_audio',
        'base_url' => 'https://voice.example.test',
        'api_key' => 'test-key',
        'model' => 's2-pro',
        'endpoint_path' => '/v1/tts',
        'enabled' => true,
        'is_default' => true,
    ]);
    Http::fake([
        'voice.example.test/*' => Http::response('mp3-bytes', 200, ['Content-Type' => 'audio/mpeg']),
    ]);

    $user = User::query()->create([
        'phone' => '13900123457',
        'nick_name' => 'Local Storybook User',
    ]);
    UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);

    $response = $this->actingAs($user)->postJson('/user/animated-storybook-video/shot-audio', [
        'shot_id' => 2,
        'english' => 'Broccoli again? Hmm.',
        'emotion' => '疑惑、失望',
        'voice_id' => 'voice-test',
    ]);

    $response->assertOk()
        ->assertJsonPath('code', 200)
        ->assertJsonPath('data.shot_id', 2)
        ->assertJsonPath('data.recommended_video_duration', 4);
    expect((string) $response->json('data.url'))->toContain('/uploads/audios/storybook/');
});
