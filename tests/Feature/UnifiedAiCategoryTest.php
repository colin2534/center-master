<?php

use App\Models\AiApiIntegration;
use App\Models\AdminUser;

function categoryProvider(array $attributes = []): AiApiIntegration
{
    return AiApiIntegration::create(array_merge([
        'category' => 'chat', 'name' => 'Test provider', 'provider' => 'openai_compatible',
        'base_url' => 'https://provider.example/v1', 'api_key' => 'private-test-key',
        'model' => 'Exact_Model-ID', 'enabled' => true, 'is_default' => false,
    ], $attributes));
}

it('never resurrects integrations on reads and returns seven empty groups', function () {
    expect(AiApiIntegration::defaultFor('chat'))->toBeNull();
    expect(AiApiIntegration::groupedForAdmin())->toHaveKeys(['chat', 'vision', 'image', 'asr', 'audio', 'video_local', 'video_cloud']);
    expect(AiApiIntegration::count())->toBe(0);
});

it('selects only the category default regardless of stale caller model', function () {
    $a = categoryProvider(['is_default' => true]);
    $b = categoryProvider(['model' => 'Another-ID']);
    $b->makeDefault();
    expect($a->fresh()->is_default)->toBeFalse()
        ->and(AiApiIntegration::defaultFor('chat', 'Exact_Model-ID')?->id)->toBe($b->id);
});

it('keeps model label separate and preserves blank submitted keys', function () {
    $admin = AdminUser::create(['name' => 'AI admin', 'phone' => '13900239001', 'password' => 'password', 'status' => 1]);
    $item = categoryProvider();
    $response = $this->actingAs($admin, 'admin')->patchJson('/api/admin/api-integrations/'.$item->id, [
        'model_label' => 'Visible label', 'api_key' => '',
    ])->assertOk()->assertJsonPath('data.integration.model_label', 'Visible label');
    expect($item->fresh()->api_key)->toBe('private-test-key')
        ->and($item->fresh()->model)->toBe('Exact_Model-ID');
    expect($response->getContent())->not->toContain('private-test-key');
});

it('sends vision requests to the independent vision default using its exact model', function () {
    categoryProvider(['is_default' => true]);
    categoryProvider(['category' => 'vision', 'model' => 'Vision-ID', 'base_url' => 'https://vision.example/v1', 'is_default' => true]);
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['choices' => []])]);
    $request = \Illuminate\Http\Request::create('/', 'POST', ['model' => 'stale-model', 'messages' => [
        ['role' => 'user', 'content' => [['type' => 'image_url', 'image_url' => ['url' => 'https://example.com/image.png']]]],
    ]]);
    app(\App\Services\AiGateway\AiGatewayService::class)->forwardChat($request, new \App\Models\AiGatewayModelPolicy(['upstream_model' => 'stale-model']));
    \Illuminate\Support\Facades\Http::assertSent(fn ($req) => $req->url() === 'https://vision.example/v1/chat/completions' && $req['model'] === 'Vision-ID');
});

it('maps fenglang multimodal requests and task results without losing reference audio', function () {
    $adapter = app(\App\Services\VideoGeneration\WorkbenchVideoModelAdapter::class);
    $config = $adapter->normalizeConfig(['provider' => 'fenglang', 'base_url' => 'https://fenglang.example/open/v1', 'api_key' => 'test-key'], 'seedance-2.5');
    $request = $adapter->buildSubmitRequest($config, ['prompt' => 'story', 'duration' => 16, 'audio' => true,
        'reference_images' => ['https://example.com/ref.png'], 'reference_audios' => ['https://example.com/voice.mp3']], fn ($url) => $url);
    expect($request['url'])->toBe('https://fenglang.example/open/v1/videos')
        ->and($request['payload']['seconds'])->toBe(16)
        ->and($request['payload']['reference_image_urls'])->toBe(['https://example.com/ref.png'])
        ->and($request['payload']['reference_audio_urls'])->toBe(['https://example.com/voice.mp3']);
    $task = $adapter->normalizeTask(['success' => true, 'task' => ['id' => 'abc', 'status' => 'completed', 'videoUrl' => 'https://example.com/video.mp4', 'cost' => 72, 'refunded' => false]], $config);
    expect($task['task_id'])->toBe('abc')->and($task['video_url'])->toBe('https://example.com/video.mp4')->and($task['cost_cny'])->toBe(7.2);
});

it('uses the asr default with input_audio and does not fabricate timestamps', function () {
    categoryProvider(['category' => 'asr', 'provider' => 'aliyun', 'model' => 'qwen-audio-3.1-asr-flash', 'is_default' => true]);
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['choices' => [['message' => ['content' => 'Hello fox.']]]])]);
    $result = app(\App\Services\Audio\AliyunAsrService::class)->transcribe('data:audio/mpeg;base64,YXVkaW8=');
    expect($result)->toBe(['text' => 'Hello fox.', 'segments' => []]);
    \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r['model'] === 'qwen-audio-3.1-asr-flash'
        && data_get($r->data(), 'messages.0.content.0.input_audio.data') === 'data:audio/mpeg;base64,YXVkaW8=');
});

it('pins submitted video routes per user rather than using a changed category default', function () {
    $route = \App\Models\AiVideoTaskRoute::create(['user_id' => 12, 'task_id' => 'task-abc',
        'config' => ['provider' => 'fenglang', 'api_key' => 'old-secret', 'base_url' => 'https://old.example']]);
    categoryProvider(['category' => 'video_cloud', 'is_default' => true, 'base_url' => 'https://new.example']);
    expect($route->fresh()->config['base_url'])->toBe('https://old.example')
        ->and($route->toArray())->not->toHaveKey('config')
        ->and(\App\Models\AiVideoTaskRoute::where('user_id', 13)->where('task_id', 'task-abc')->first())->toBeNull();
});

it('initializes nine providers idempotently without recreating a bulk catalog or deleting projects', function () {
    categoryProvider(['category' => 'image', 'provider' => 'toapis', 'model' => 'gpt-image-2']);
    categoryProvider(['category' => 'audio', 'provider' => 'fish_audio', 'model' => 's2-pro']);
    $canvas = \App\Models\CreativeCanvas::create(['user_id' => 5, 'title' => 'Keep project', 'graph' => ['nodes' => [], 'edges' => []], 'revision' => 1]);
    $initializer = app(\App\Services\AiGateway\InitializeUnifiedAiIntegrations::class);
    $initializer->run(['apifan' => 'test-a', 'aliyun' => 'test-b', 'fenglang' => 'test-c']);
    $initializer->run([]);
    expect(AiApiIntegration::count())->toBe(9)
        ->and(AiApiIntegration::where('enabled', true)->where('is_default', true)->count())->toBe(7)
        ->and(\App\Models\AiApiIntegrationModel::count())->toBe(0)
        ->and($canvas->fresh()->title)->toBe('Keep project');
});

it('rejects incomplete defaults transactionally and allows disabled reserve providers', function () {
    $admin = AdminUser::create(['name' => 'AI admin', 'phone' => '13900239002', 'password' => 'password', 'status' => 1]);
    $payload = ['category' => 'chat', 'provider' => 'deepseek', 'name' => 'Reserve', 'base_url' => 'https://api.deepseek.com/v1', 'model' => 'deepseek-chat', 'enabled' => false];
    $this->actingAs($admin, 'admin')->postJson('/api/admin/api-integrations', $payload)->assertCreated();
    $this->postJson('/api/admin/api-integrations', array_merge($payload, ['is_default' => true]))->assertUnprocessable();
    expect(AiApiIntegration::count())->toBe(1);
});

it('queries a local task against its pinned route after the default changes', function () {
    categoryProvider(['category' => 'video_local', 'provider' => 'h3_comfy', 'base_url' => 'https://new.example', 'is_default' => true]);
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Http::fake(['old.example/history/job-1' => \Illuminate\Support\Facades\Http::response([])]);
    $service = app(\App\Services\VideoGeneration\H3ComfyVideoService::class)->withRoute(['base_url' => 'https://old.example', 'api_key' => 'old-key', 'transport' => 'comfy']);
    expect($service->status('job-1')['status'])->toBe('processing');
    \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r->url() === 'https://old.example/history/job-1');
});

it('rejects local-only cloud references before a paid submission', function () {
    $resolver = app(\App\Services\Media\PublicVideoReference::class);
    expect($resolver->resolve('https://cdn.example.com/voice.mp3'))->toBe('https://cdn.example.com/voice.mp3');
    expect(fn () => $resolver->resolve('http://127.0.0.1:8000/uploads/voice.mp3'))->toThrow(\RuntimeException::class);
    expect(fn () => $resolver->resolve('data:image/png;base64,YQ=='))->toThrow(\RuntimeException::class);
});

it('uses category availability rather than retired policy routing while retaining key restrictions', function () {
    categoryProvider(['is_default' => true]);
    $user = \App\Models\User::create(['phone' => '13800999801', 'nick_name' => 'Test']);
    \App\Models\UserWallet::create(['id' => $user->id, 'balance' => 100]);
    $key = \App\Models\PlatformApiKey::create(['user_id' => $user->id, 'name' => 'Test', 'key_prefix' => 'test', 'key_hash' => hash('sha256', 'test'), 'status' => 'active']);
    \App\Models\AiGatewayModelPolicy::create(['model' => 'Exact_Model-ID', 'upstream_model' => 'wrong-old-ID', 'provider' => 'old-provider', 'type' => 'chat', 'enabled' => false]);
    [, $policy] = app(\App\Services\AiGateway\AiGatewayService::class)->prepareAccess($key, 'chat', 'stale-selection', \Illuminate\Http\Request::create('/', 'POST'));
    expect($policy->upstream_model)->toBe('Exact_Model-ID')->and($policy->provider)->toBe('openai_compatible');
    $key->update(['allowed_models' => ['some-other-model']]);
    expect(fn () => app(\App\Services\AiGateway\AiGatewayService::class)->prepareAccess($key, 'chat', null, \Illuminate\Http\Request::create('/', 'POST')))->toThrow(\RuntimeException::class, 'Model is not allowed');
});

it('finds a pinned cloud route from raw or encoded IDs without requiring current defaults', function () {
    $user = \App\Models\User::create(['phone' => '13800999802', 'nick_name' => 'Owner']);
    $taskId = 'fenglang_'.rtrim(strtr(base64_encode('job-123'), '+/', '-_'), '=');
    $config = app(\App\Services\VideoGeneration\WorkbenchVideoModelAdapter::class)->normalizeConfig([
        'provider' => 'fenglang', 'model' => 'seedance-2.5', 'base_url' => 'https://pinned.example/open/v1', 'api_key' => 'pinned-key'], 'seedance-2.5');
    \App\Models\AiVideoTaskRoute::create(['user_id' => $user->id, 'task_id' => $taskId, 'config' => $config]);
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Http::fake(['pinned.example/open/v1/tasks/job-123' => \Illuminate\Support\Facades\Http::response(['success' => true, 'task' => ['id' => 'job-123', 'status' => 'completed', 'videoUrl' => 'https://cdn.example/video.mp4']])]);
    $this->actingAs($user)->postJson('/user/animated-storybook-video/shot-video/status', ['task_id' => 'job-123', 'model' => 'stale-model'])->assertOk()->assertJsonPath('data.status', 'completed');
    $this->getJson('/user/animated-storybook-video/shot-video/'.$taskId)->assertOk()->assertJsonPath('data.video_url', 'https://cdn.example/video.mp4');
    $other = \App\Models\User::create(['phone' => '13800999803', 'nick_name' => 'Other']);
    $this->actingAs($other)->getJson('/user/animated-storybook-video/shot-video/'.$taskId)->assertForbidden();
});
