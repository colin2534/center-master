<?php

use App\Models\AiApiIntegration;
use App\Models\User;
use App\Models\UserWallet;
use Illuminate\Support\Facades\Http;

it('plans canvas Seedance shots without submitting media jobs', function () {
    $user = User::create(['phone' => '139'.random_int(10000000, 99999999), 'nick_name' => 'Canvas Planner']);
    UserWallet::query()->updateOrCreate(['id' => $user->id], ['balance' => 10, 'total_consumption' => 0]);
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT, 'name' => 'Planner', 'provider' => 'openlux',
        'base_url' => 'https://planner.invalid/v1', 'api_key' => 'test-key', 'model' => 'planner-model',
        'endpoint_path' => '/chat/completions', 'enabled' => true, 'is_default' => true,
    ]);
    config(['ai_gateway.storybook_plan_model' => 'planner-model']);
    Http::fake(['https://planner.invalid/*' => Http::response([
        'choices' => [['message' => ['content' => json_encode(['shots' => [[
            'id' => 's1', 'duration' => 12, 'description' => 'The fox touches a carrot at the dining table.',
            'shot_size' => 'medium shot', 'lighting' => 'warm window light',
            'speech_lines' => [['type'=>'voiceover','speaker'=>'旁白','content'=>'Narrator text']],
            'beats' => [['type'=>'action_phase','visual_focus'=>'The fox and carrot','filmable_action'=>'The fox reaches toward the carrot.']],
            'sound' => 'soft magic chime', 'camera' => 'gentle push-in', 'start_state' => 'Carrot unchanged',
            'end_state' => 'Fox holds a lollipop', 'split_reason' => '',
        ]], 'continuity_assets' => [[
            'name'=>'Little fox','kind'=>'character','reason'=>'Recurring lead','first_shot'=>'s1','last_shot'=>'s1','state_note'=>'Identity remains stable',
        ]]], JSON_UNESCAPED_UNICODE)]]], 'usage' => [],
    ])]);

    $response = $this->actingAs($user)->postJson('/user/creative-canvases/story-plan', [
        'stage' => 'shots', 'script' => 'A fox touches a carrot and it becomes a lollipop.', 'style' => '',
        'assets' => [], 'shots' => [], 'confirmed' => ['shots' => false, 'assets' => false],
    ]);

    $response->assertOk()->assertJsonPath('data.shots.0.duration', 12)->assertJsonPath('data.shots.0.id', 's1');
    Http::assertSentCount(1);
    Http::assertSent(function ($request) {
        $messages = (array) data_get(json_decode($request->body(), true), 'messages', []);
        $system = implode("\n", array_map(fn ($message) => (string) ($message['content'] ?? ''), $messages));
        return str_ends_with($request->url(), '/chat/completions')
            && str_contains($system, '每镜只承担一个主要叙事功能')
            && str_contains($system, '不要习惯性把所有镜头写成10、12或15秒');
    });
});

it('rejects prompt planning before assets are confirmed', function () {
    Http::preventStrayRequests();
    $user = User::create(['phone' => '138'.random_int(10000000, 99999999), 'nick_name' => 'Canvas Planner']);
    $this->actingAs($user)->postJson('/user/creative-canvases/story-plan', [
        'stage' => 'prompts', 'script' => 'A complete story.', 'style' => '', 'assets' => [], 'shots' => [],
        'confirmed' => ['shots' => true, 'assets' => false],
    ])->assertStatus(422);
    Http::assertNothingSent();
});

it('assembles the H3 six-section prompt structure locally when selected', function () {
    $user = User::create(['phone' => '136'.random_int(10000000, 99999999), 'nick_name' => 'Canvas H3 Planner']);
    UserWallet::query()->updateOrCreate(['id' => $user->id], ['balance' => 10, 'total_consumption' => 0]);
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT, 'name' => 'H3 Planner', 'provider' => 'openlux',
        'base_url' => 'https://h3-planner.invalid/v1', 'api_key' => 'test-key', 'model' => 'planner-model',
        'endpoint_path' => '/chat/completions', 'enabled' => true, 'is_default' => true,
    ]);
    config(['ai_gateway.storybook_plan_model' => 'planner-model']);
    $payload = [
        'stage'=>'prompts', 'prompt_target'=>'h3', 'script'=>'一个完整的测试故事。', 'style'=>'',
        'assets'=>[['id'=>'a1','name'=>'角色','kind'=>'character','role'=>'identity','description'=>'锁定角色','prompt'=>'','url'=>'/fox.png']],
        'shots'=>[['id'=>'s1','duration'=>12,'description'=>'连续动作','shot_size'=>'中景','lighting'=>'自然光','speech_lines'=>[],'sound'=>'环境声','camera'=>'轻推','start_state'=>'开始','end_state'=>'结束','split_reason'=>'','asset_ids'=>['a1']]],
        'confirmed'=>['shots'=>true,'assets'=>true],
    ];
    $this->actingAs($user)->postJson('/user/creative-canvases/story-plan', $payload)
        ->assertOk()->assertJsonPath('data.shots.0.id', 's1')
        ->assertJsonPath('data.billing.mode', 'local_assembly')
        ->assertJsonPath('data.shots.0.prompt', fn ($prompt) => str_contains($prompt, 'subject_definitions:')
            && str_contains($prompt, '<Picture 1>'));
    Http::assertNothingSent();
});

it('rejects opening frames as assets because composition belongs to the shot', function () {
    Http::preventStrayRequests();
    $user = User::create(['phone' => '137'.random_int(10000000, 99999999), 'nick_name' => 'Canvas Assets']);
    UserWallet::query()->updateOrCreate(['id' => $user->id], ['balance' => 10, 'total_consumption' => 0]);
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT, 'name' => 'Planner Assets', 'provider' => 'openlux',
        'base_url' => 'https://assets.invalid/v1', 'api_key' => 'test-key', 'model' => 'planner-model',
        'endpoint_path' => '/chat/completions', 'enabled' => true, 'is_default' => true,
    ]);
    config(['ai_gateway.storybook_plan_model' => 'planner-model']);
    Http::fake(['https://assets.invalid/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
        'assets' => [['id'=>'a1','name'=>'开场构图','kind'=>'opening_frame','role'=>'first_frame','description'=>'构图',' Rhythm'=>'','prompt'=>'构图','shot_ids'=>['s1']]],
        'shots' => [['id'=>'s1','asset_ids'=>['a1']]],
    ], JSON_UNESCAPED_UNICODE)]]], 'usage'=>[]])]);
    $shot = ['id'=>'s1','duration'=>12,'description'=>'动作','shot_size'=>'中景','lighting'=>'自然光','speech_lines'=>[['type'=>'voiceover','speaker'=>'旁白','content'=>'旁白']], 'sound'=>'环境声','camera'=>'轻推','start_state'=>'开始','end_state'=>'结束','split_reason'=>''];
    $this->actingAs($user)->postJson('/user/creative-canvases/story-plan', ['stage'=>'assets','script'=>'一个完整的测试故事。','style'=>'','assets'=>[],'shots'=>[$shot],'confirmed'=>['shots'=>true,'assets'=>false]])->assertStatus(502);
});

it('requires reusable stage-state assets for changes that persist into later shots', function () {
    $schema = file_get_contents(app_path('Http/Controllers/User/StorybookVideoController.php'));
    $rules = file_get_contents(resource_path('agents/canvas-seedance-story/SKILL.md'));
    expect($schema)->toContain('"continuity_assets"')->toContain('"state_note"');
    expect($rules)->toContain('连续性资产候选账本')
        ->toContain('同一场景的阶段状态资产')
        ->toContain('状态持续存在的全部后续镜头');
});

it('keeps asset prompts static and separate from story actions', function () {
    $schema = file_get_contents(app_path('Http/Controllers/User/StorybookVideoController.php'));
    $rules = file_get_contents(resource_path('agents/canvas-seedance-story/SKILL.md'));

    expect($schema)->toContain('prompt只生成一个静态资产设计')
        ->toContain('不写剧情过程、角色动作、镜头时间线');
    expect($rules)->toContain('只负责生成一张可复用的静态标准资产图')
        ->toContain('像“水杯与杯中水”只设计一款静态水杯');
});
