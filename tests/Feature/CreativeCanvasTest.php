<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function canvasTestUser(): User {
    return User::create(['phone' => '135'.random_int(10000000, 99999999), 'nick_name' => 'Canvas Test']);
}

it('saves and restores graphs while rejecting stale updates and other users', function () {
    $owner = canvasTestUser();
    $canvas = $this->actingAs($owner)->postJson('/user/creative-canvases', ['title' => '首帧测试'])->assertOk()->json('data');
    expect($canvas)->toHaveKey('revision', 1);
    $payload = ['title' => '首帧版本', 'revision' => $canvas['revision'], 'graph' => [
        'nodes' => [['id' => 'image', 'type' => 'creative', 'position' => ['x'=>10,'y'=>20], 'data' => ['kind'=>'image','url'=>'https://example.com/image.png']]],
        'edges' => [], 'viewport' => ['x'=>20,'y'=>30,'zoom'=>0.7],
    ]];
    $url = '/user/creative-canvases/'.$canvas['id'];
    $this->putJson($url, $payload)->assertOk()->assertJsonPath('data.revision', 2);
    $this->getJson($url)->assertOk()->assertJsonPath('data.graph.nodes.0.data.url','https://example.com/image.png');
    $this->putJson($url, $payload)->assertStatus(409);
    $this->actingAs(canvasTestUser())->getJson($url)->assertNotFound();
    $this->putJson($url, $payload)->assertNotFound();
    $this->getJson('/user/creative-canvases')->assertJsonCount(0,'data.items');
});

it('rejects dangling edges and unsupported uploads', function () {
    $this->actingAs(canvasTestUser());
    $id = $this->postJson('/user/creative-canvases',['title'=>'验证'])->json('data.id');
    $this->putJson('/user/creative-canvases/'.$id, ['title'=>'验证','revision'=>1,'graph'=>[
        'nodes'=>[], 'edges'=>[['id'=>'e','source'=>'missing','target'=>'also-missing']], 'viewport'=>['x'=>0,'y'=>0,'zoom'=>1],
    ]])->assertStatus(422);
    Storage::fake('public');
    $this->postJson('/user/creative-canvases/upload',['file'=>UploadedFile::fake()->create('bad.html',1,'text/html')])->assertStatus(422);
    $this->postJson('/user/creative-canvases/upload',['file'=>UploadedFile::fake()->image('reference.png')])->assertOk()->assertJsonStructure(['data'=>['url','name','mime']]);
});

it('deletes only a canvas owned by the signed in user', function () {
    $owner = canvasTestUser();
    $other = canvasTestUser();
    $canvasId = $this->actingAs($owner)->postJson('/user/creative-canvases', ['title' => '待删除画布'])->json('data.id');

    $this->actingAs($other)->deleteJson('/user/creative-canvases/'.$canvasId)->assertNotFound();
    $this->assertDatabaseHas('creative_canvases', ['id' => $canvasId]);

    $this->actingAs($owner)->deleteJson('/user/creative-canvases/'.$canvasId)->assertOk();
    $this->assertDatabaseMissing('creative_canvases', ['id' => $canvasId]);
});

it('persists an upscale node in a canvas graph', function () {
    $this->actingAs(canvasTestUser());
    $id = $this->postJson('/user/creative-canvases', ['title' => '超分流程'])->json('data.id');

    $this->putJson('/user/creative-canvases/'.$id, [
        'title' => '超分流程', 'revision' => 1,
        'graph' => ['nodes' => [[
            'id' => 'upscale', 'type' => 'creative', 'position' => ['x' => 10, 'y' => 20],
            'data' => ['kind' => 'upscaleGen', 'title' => '本地2K超分'],
        ]], 'edges' => [], 'viewport' => ['x' => 0, 'y' => 0, 'zoom' => 1]],
    ])->assertOk()->assertJsonPath('data.graph.nodes.0.data.kind', 'upscaleGen');
});

it('persists a story script node and its staged plan', function () {
    $this->actingAs(canvasTestUser());
    $id = $this->postJson('/user/creative-canvases', ['title' => '通用故事视频'])->json('data.id');
    $plan = ['version' => 1, 'stage' => 'shots', 'script' => '一个产品从问题走向解决。', 'style' => '电影广告', 'shots' => [], 'assets' => [], 'confirmed' => ['shots' => false, 'assets' => false, 'prompts' => false]];

    $this->putJson('/user/creative-canvases/'.$id, [
        'title' => '通用故事视频', 'revision' => 1,
        'graph' => ['nodes' => [[
            'id' => 'script', 'type' => 'creative', 'position' => ['x' => 10, 'y' => 20],
            'data' => ['kind' => 'storyScript', 'title' => '脚本分析', 'storyPlan' => $plan],
        ]], 'edges' => [], 'viewport' => ['x' => 0, 'y' => 0, 'zoom' => 1]],
    ])->assertOk()->assertJsonPath('data.graph.nodes.0.data.storyPlan.script', $plan['script']);
});

it('persists a director console node and its plan', function () {
    $this->actingAs(canvasTestUser());
    $id = $this->postJson('/user/creative-canvases', ['title' => '导演台'])->json('data.id');
    $this->putJson('/user/creative-canvases/'.$id, [
        'title' => '导演台', 'revision' => 1,
        'graph' => ['nodes' => [[
            'id' => 'director', 'type' => 'creative', 'position' => ['x' => 10, 'y' => 20],
            'data' => ['kind' => 'directorConsole', 'title' => '导演台', 'directorPlan' => ['stage' => 'script', 'script' => '测试故事']],
        ]], 'edges' => [], 'viewport' => ['x' => 0, 'y' => 0, 'zoom' => 1]],
    ])->assertOk()->assertJsonPath('data.graph.nodes.0.data.directorPlan.script', '测试故事');
});

it('resolves a Fish Audio voice id to a cached sample audio URL', function () {
    config([
        'voice_clone.base_url' => 'https://api.fish.test',
        'voice_clone.api_key' => 'fish-test-key',
    ]);
    configureAiCategoryForTest('audio');
    Storage::fake('public');
    Http::fake([
        'https://api.fish.test/model/voice-001' => Http::response([
            '_id' => 'voice-001',
            'title' => '小狐狸音色',
            'samples' => [['audio' => 'https://cdn.fish.test/sample.mp3']],
        ]),
        'https://cdn.fish.test/sample.mp3' => Http::response('mp3-bytes', 200, ['Content-Type' => 'audio/mpeg']),
    ]);

    $this->actingAs(canvasTestUser())
        ->postJson('/user/creative-canvases/fish-voice-sample', ['voice_id' => 'voice-001'])
        ->assertOk()
        ->assertJsonPath('data.voice_id', 'voice-001')
        ->assertJsonPath('data.name', '小狐狸音色')
        ->assertJsonPath('data.url', fn ($url) => str_contains($url, '/storage/creative-canvas/'));

    expect(Storage::disk('public')->allFiles())->toHaveCount(1);
});

it('uploads local audio to Youkou before a cloud video request uses it', function () {
    $audioPath = public_path('uploads/testing/voice-reference.wav');
    \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($audioPath));
    \Illuminate\Support\Facades\File::put($audioPath, 'wav-bytes');
    Http::fake([
        'https://youkou.example.test/v1/media/uploads' => Http::response(['url' => 'https://cdn.youkou.test/voice.wav']),
    ]);

    $controller = app(\App\Http\Controllers\User\StorybookVideoController::class);
    $method = new ReflectionMethod($controller, 'resolveVideoAudioInput');
    $method->setAccessible(true);
    $url = $method->invoke($controller, url('/uploads/testing/voice-reference.wav'), 'youkou', [
        'base_url' => 'https://youkou.example.test/v1',
        'api_key' => 'youkou-test-key',
    ]);

    expect($url)->toBe('https://cdn.youkou.test/voice.wav');
    Http::assertSent(fn ($request) => $request->url() === 'https://youkou.example.test/v1/media/uploads'
        && str_contains((string) $request->body(), 'wav-bytes'));
    \Illuminate\Support\Facades\File::delete($audioPath);
});
