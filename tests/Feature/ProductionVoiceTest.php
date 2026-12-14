<?php

use App\Models\AiApiIntegration;
use App\Models\User;
use App\Models\ProductionVoice;
use App\Models\ProductionTask;
use App\Jobs\RunProductionSpeech;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->user = User::create(['email' => 'voice@example.invalid', 'password' => 'test']);
    config(['production_media.allowed_user_ids' => [(string) $this->user->id]]);
    AiApiIntegration::create(['category' => 'audio', 'name' => '百炼', 'provider' => 'aliyun',
        'base_url' => 'https://example.cn-beijing.maas.aliyuncs.com', 'api_key' => 'test-secret',
        'model' => 'cosyvoice-v3.5-flash', 'enabled' => true, 'is_default' => true]);
});

it('queues speech once per request and keeps tasks private to the owner', function () {
    Queue::fake();
    $voice = ProductionVoice::create(['user_id' => $this->user->id, 'name' => '测试音色', 'voice_id' => 'voice-1',
        'model' => 'cosyvoice-v3.5-flash', 'workspace_host' => 'example.cn-beijing.maas.aliyuncs.com', 'kind' => 'existing', 'active' => true]);
    $payload = ['voice_id' => $voice->id, 'text' => '你好', 'request_key' => 'test-request-12345678'];
    $this->actingAs($this->user, 'web')->postJson('/user/production/speech', $payload)->assertJsonPath('status', 'success');
    $this->postJson('/user/production/speech', $payload)->assertJsonPath('status', 'success');
    expect(ProductionTask::count())->toBe(1);
    Queue::assertPushed(RunProductionSpeech::class, 1);
    $other = User::create(['email' => 'other@example.invalid', 'password' => 'test']);
    $this->actingAs($other, 'web')->getJson('/user/production/tasks/'.ProductionTask::first()->id)->assertNotFound();
});

it('synthesizes speech through Bailian and saves the result privately', function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    $wav = 'RIFF'.pack('V', 0x7fffffff).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 24000, 48000, 2, 16).'data'.pack('V', 0x7fffffff)."\0\0\0\0";
    Http::fake([
        'example.cn-beijing.maas.aliyuncs.com/*' => Http::response(['output' => ['audio' => ['url' => 'https://result.oss-cn-beijing.aliyuncs.com/a.wav']]], 200),
        'result.oss-cn-beijing.aliyuncs.com/*' => Http::response($wav, 200),
    ]);
    $voice = ProductionVoice::create(['user_id' => $this->user->id, 'name' => '测试音色', 'voice_id' => 'voice-1',
        'model' => 'cosyvoice-v3.5-flash', 'workspace_host' => 'example.cn-beijing.maas.aliyuncs.com', 'kind' => 'existing', 'active' => true]);
    $task = ProductionTask::create(['user_id' => $this->user->id, 'voice_id' => $voice->id, 'kind' => 'speech', 'status' => 'queued',
        'text' => '你好', 'request_key' => 'test-request-12345678', 'rate' => 1, 'volume' => 50]);
    (new RunProductionSpeech($task->id))->handle(app(\App\Services\Production\BailianVoiceService::class));
    expect($task->fresh()->status)->toBe('completed');
    Storage::disk('local')->assertExists($task->fresh()->audio_path);
    expect(unpack('V', substr(Storage::disk('local')->get($task->fresh()->audio_path), 40, 4))[1])->toBe(4);
});

it('creates a designed voice through the configured Bailian service', function () {
    Http::preventStrayRequests();
    Http::fake(['example.cn-beijing.maas.aliyuncs.com/*' => Http::response(['output' => ['voice_id' => 'voice-123']], 200)]);
    $this->actingAs($this->user, 'web')->postJson('/user/production/voices', [
        'name' => '温暖女声', 'mode' => 'designed', 'description' => '温暖自然的普通话女声',
    ])->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('data.voice_id', 'voice-123')->assertDontSee('test-secret');
    Http::assertSent(fn ($request) => str_contains($request->url(), '/customization') && $request['model'] === 'voice-enrollment');
});

it('requires authorization for cloning and isolates voice records', function () {
    Http::preventStrayRequests();
    $this->actingAs($this->user, 'web')->postJson('/user/production/voices', [
        'name' => '复刻', 'mode' => 'cloned', 'audio_url' => 'https://example.org/audio.wav', 'consent' => false,
    ])->assertStatus(422);
    Http::assertNothingSent();
});

it('accepts an uploaded reference audio and sends it directly to Bailian', function () {
    Http::preventStrayRequests();
    Http::fake(['example.cn-beijing.maas.aliyuncs.com/*' => Http::response(['output' => ['voice_id' => 'clone-123']], 200)]);
    $wav = 'RIFF'.pack('V', 40).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 24000, 48000, 2, 16).'data'.pack('V', 4)."\0\0\0\0";
    $file = UploadedFile::fake()->createWithContent('sample.wav', $wav);
    $this->actingAs($this->user, 'web')->post('/user/production/voices', [
        'name' => '我的声音', 'mode' => 'cloned', 'audio_file' => $file, 'consent' => '1',
    ])->assertOk()->assertJsonPath('data.voice_id', 'clone-123');
    Http::assertSent(fn ($request) => $request['input']['audio'] === 'data:audio/wav;base64,'.base64_encode($wav));
});
