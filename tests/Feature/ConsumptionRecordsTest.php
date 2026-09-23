<?php

use App\Models\User;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use App\Models\AiApiIntegration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

function makeConsumptionRecordUser(): User
{
    return User::query()->create([
        'phone' => '137'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT),
        'nick_name' => 'Consumption Record User',
    ]);
}

function createConsumptionRecord(User $user, string $detail, float $amount, array $data, int $type): UserTransaction
{
    return UserTransaction::query()->create([
        'user_id' => $user->id,
        'point_type' => 'balance',
        'type' => false,
        'price' => $amount,
        'detail' => $detail,
        'transaction_data' => $data,
        'transaction_type' => $type,
        'transaction_at' => Carbon::parse('2026-07-12 10:00:00'),
    ]);
}

it('lists image animation and voice charges in the unified consumption records', function () {
    $user = makeConsumptionRecordUser();

    createConsumptionRecord($user, 'AI image generation', 0.30, [
        'source' => 'ai_gateway',
        'request_type' => 'image_generation',
        'model' => 'gpt-image-2',
    ], UserTransaction::TransactionType_AiGateway);
    createConsumptionRecord($user, 'Animated shot video generation', 0.80, [
        'source' => 'animated_storybook_video',
        'model' => 'wan2.6-flash',
    ], UserTransaction::TransactionType_AiGateway);
    createConsumptionRecord($user, 'Fish Audio TTS fee', 0.12, [
        'source' => 'voice_clone',
        'billing_type' => 'tts',
    ], UserTransaction::TransactionType_Voice);

    $response = $this->actingAs($user, 'web')->getJson('/user/ai/workflow/records');

    $response->assertOk()
        ->assertJsonPath('code', 200)
        ->assertJsonPath('data.total', 3)
        ->assertJsonCount(3, 'data.data')
        ->assertJsonFragment(['amount' => 0.3])
        ->assertJsonFragment(['amount' => 0.8])
        ->assertJsonFragment(['amount' => 0.12])
        ->assertJsonFragment(['source_label' => '图片生成'])
        ->assertJsonFragment(['source_label' => '动画绘本视频'])
        ->assertJsonFragment(['source_label' => '语音合成']);
});

it('records an animated storybook AI planning charge after a successful plan', function () {
    $user = makeConsumptionRecordUser();
    UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT,
        'name' => 'Test Chat',
        'provider' => 'test',
        'base_url' => 'https://planner.test/v1',
        'api_key' => 'test-key',
        'model' => 'planner-test-model',
        'endpoint_path' => '/chat/completions',
        'enabled' => true,
        'is_default' => true,
    ]);

    $plan = [
        'assets' => [
            'characters' => [
                ['id' => 'little-cat', 'name' => '小猫', 'role' => '主角', 'visual' => '橘色小猫，圆眼睛，穿蓝色背带裤。', 'personality' => '好奇、友善。', 'notes' => '所有镜头保持橘色毛发和蓝色背带裤。'],
                ['id' => 'little-girl', 'name' => '小女孩', 'role' => '朋友', 'visual' => '扎马尾的小女孩，穿黄色连衣裙。', 'personality' => '开朗、耐心。', 'notes' => '所有镜头保持马尾和黄色连衣裙。'],
            ],
            'scenes' => [
                ['id' => 'garden', 'name' => '小花园', 'visual' => '有花草和石子路的小花园。', 'usage' => '故事主要发生地。'],
            ],
            'props' => [],
            'costumes' => [
                ['id' => 'cat-overalls', 'name' => '小猫背带裤', 'visual' => '蓝色牛仔背带裤。', 'usage' => '小猫所有镜头保持一致。'],
            ],
        ],
        'shots' => [[
            'id' => 1,
            'recommended_edit_duration' => 4,
            'english' => 'Little Cat waved to a little girl.',
            'chinese' => '小猫向小女孩挥了挥手。',
            'scene' => '小猫在小花园的石子路上向小女孩挥手。',
            'emotion' => '开心',
            'linked_assets' => '小猫、小女孩、小花园、小猫背带裤',
            'image_prompt' => '小花园里，穿蓝色背带裤的橘色小猫向穿黄色连衣裙的小女孩挥手，儿童绘本风格，画面中不要文字。',
            'story_fact' => '只表现小猫向小女孩挥手，不推进后续剧情。',
            'animation_beats' => '0-1秒抬手，1-2秒挥手，2-3秒微笑停住。',
        ]],
        'publish' => ['title' => '测试标题', 'description' => '测试简介', 'tags' => ['测试']],
    ];

    Http::fake([
        'planner.test/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => json_encode($plan, JSON_UNESCAPED_UNICODE)]]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50],
        ], 200),
    ]);

    $this->actingAs($user, 'web')
        ->postJson('/user/animated-storybook-video/story-plan', [
            'script' => 'Little Cat waved to a little girl.',
            'style_anchor' => 'Children storybook style.',
            'asset_summary' => '故事主角',
        ])
        ->assertOk()
        ->assertJsonPath('code', 200)
        ->assertJsonPath('data.assets.characters.0.name', '小猫')
        ->assertJsonPath('data.assets.characters.1.name', '小女孩');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://planner.test/v1/chat/completions'
            && $request['max_tokens'] >= 2400
            && $request['response_format']['type'] === 'json_object';
    });

    expect(UserTransaction::query()
        ->where('user_id', $user->id)
        ->whereJsonContains('transaction_data->source', 'animated_storybook_plan')
        ->exists())->toBeTrue();
});

it('filters consumption records by the requested inclusive date range', function () {
    $user = makeConsumptionRecordUser();

    $old = createConsumptionRecord($user, 'Old charge', 0.30, ['source' => 'ai_gateway'], UserTransaction::TransactionType_AiGateway);
    $old->update(['transaction_at' => Carbon::parse('2026-07-10 23:59:59')]);
    $inside = createConsumptionRecord($user, 'Today charge', 0.80, ['source' => 'animated_storybook_video'], UserTransaction::TransactionType_AiGateway);
    $inside->update(['transaction_at' => Carbon::parse('2026-07-12 10:30:00')]);
    $future = createConsumptionRecord($user, 'Future charge', 0.12, ['source' => 'voice_clone'], UserTransaction::TransactionType_Voice);
    $future->update(['transaction_at' => Carbon::parse('2026-07-13 00:00:00')]);

    $this->actingAs($user, 'web')
        ->getJson('/user/ai/workflow/records?start_date=2026-07-12&end_date=2026-07-12')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $inside->id);
});

it('rejects an animated story plan when the user-editable image prompt is not Chinese', function () {
    $user = makeConsumptionRecordUser();
    UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT,
        'name' => 'Test Chat',
        'provider' => 'test',
        'base_url' => 'https://planner.test/v1',
        'api_key' => 'test-key',
        'model' => 'planner-test-model',
        'endpoint_path' => '/chat/completions',
        'enabled' => true,
        'is_default' => true,
    ]);

    $plan = [
        'assets' => [
            'characters' => [
                ['id' => 'little-fox', 'name' => '小狐狸', 'role' => '主角', 'visual' => '橙色小狐狸。', 'personality' => '友善。', 'notes' => '保持毛色一致。'],
            ],
            'scenes' => [],
            'props' => [],
            'costumes' => [],
        ],
        'shots' => [[
            'id' => 1,
            'recommended_edit_duration' => 4,
            'english' => 'Little Fox waved.',
            'chinese' => '小狐狸挥了挥手。',
            'scene' => '小狐狸站在森林小路上挥手。',
            'emotion' => '开心',
            'linked_assets' => 'Little Fox, forest path',
            'image_prompt' => 'A little fox waves on a forest path, no text.',
            'story_fact' => '只表现小狐狸挥手，不推进后续剧情。',
            'animation_beats' => '0-1秒抬手，1-2秒挥手，2-3秒微笑停住。',
        ]],
        'publish' => ['title' => '中文标题', 'description' => '中文简介', 'tags' => ['中文标签']],
    ];

    Http::fake([
        'planner.test/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => json_encode($plan, JSON_UNESCAPED_UNICODE)]]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50],
        ], 200),
    ]);

    $this->actingAs($user, 'web')
        ->postJson('/user/animated-storybook-video/story-plan', [
            'script' => 'Little Fox waved.',
            'style_anchor' => '儿童绘本风格。',
            'asset_summary' => '小狐狸',
        ])
        ->assertStatus(500)
        ->assertJsonPath('code', 500);
});
