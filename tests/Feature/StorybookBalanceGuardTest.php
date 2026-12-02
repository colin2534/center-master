<?php

use App\Models\User;
use App\Models\UserWallet;
use App\Services\VoiceBillingService;
use Illuminate\Support\Facades\Http;

function makeStorybookUser(float $balance = 0): User
{
    $user = User::query()->create([
        'phone' => '1390088'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
        'nick_name' => 'Storybook User',
    ]);

    UserWallet::query()->create([
        'id' => $user->id,
        'balance' => $balance,
    ]);

    return $user;
}

it('blocks animated story planning before calling the upstream when balance is zero', function () {
    Http::fake();
    $user = makeStorybookUser(0);

    $this->actingAs($user, 'web')
        ->postJson('/user/animated-storybook-video/story-plan', [
            'script' => 'Once upon a time, a little fox went into the forest.',
        ])
        ->assertStatus(402)
        ->assertJsonPath('code', 402)
        ->assertJsonPath('msg', '余额不足，请先充值后再生成绘本。');

    Http::assertNothingSent();
});

it('blocks storybook tts assembly before generating any audio when balance is zero', function () {
    Http::fake();
    $user = makeStorybookUser(0);

    $this->actingAs($user, 'web')
        ->postJson('/user/storybook-video/assemble', [
            'use_tts' => true,
            'voice_id' => 'voice-test',
            'shots' => [[
                'index' => 1,
                'image_url' => 'https://example.com/shot.png',
                'english' => 'The little fox walked into the forest.',
                'chinese' => '小狐狸走进了森林。',
                'duration' => 5,
            ]],
        ])
        ->assertStatus(402)
        ->assertJsonPath('code', 402)
        ->assertJsonPath('msg', '余额不足，请先充值后再生成绘本。');

    Http::assertNothingSent();
});

it('allows fish audio with any positive starting balance even when the charge makes it negative', function () {
    $user = makeStorybookUser(0.001);
    $billing = app(VoiceBillingService::class);
    $text = str_repeat('a', 1000);

    $result = $billing->chargeTts((int) $user->id, $text);

    expect($result['billed_amount'])->toBe(0.54)
        ->and((float) $user->fresh()->wallet->balance)->toBe(-0.539);
});

it('blocks fish audio when the starting balance is not positive', function () {
    $user = makeStorybookUser(-0.001);
    $billing = app(VoiceBillingService::class);
    $text = str_repeat('a', 1000);
    $billing->chargeTts((int) $user->id, $text);
})->throws(\App\Exceptions\RunException::class);

it('allows animated story chat planning to start with any positive balance', function () {
    config([
        'ai_gateway.yunwu_api_key' => 'test-key',
        'ai_gateway.yunwu_base_url' => 'https://chat.example.test/v1',
        'ai_gateway.default_chat_model' => 'gpt-test',
    ]);
    configureAiCategoryForTest('chat');
    Http::fake([
        '*' => Http::response([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'assets' => [
                            'characters' => [[
                                'id' => 'little-fox',
                                'name' => '小狐狸',
                                'role' => '主角',
                                'visual' => '橙色小狐狸，白色脸颊。',
                                'personality' => '友善。',
                                'notes' => '所有镜头保持毛色一致。',
                            ]],
                            'scenes' => [[
                                'id' => 'forest',
                                'name' => '森林',
                                'visual' => '明亮的儿童绘本森林。',
                                'usage' => '故事发生地。',
                            ]],
                            'props' => [],
                            'costumes' => [],
                        ],
                        'shots' => [[
                            'id' => 1,
                            'recommended_edit_duration' => 4,
                            'english' => 'The fox smiled.',
                            'chinese' => '小狐狸笑了。',
                            'scene' => '森林里的小狐狸微笑。',
                            'emotion' => '开心',
                            'linked_assets' => '小狐狸、森林',
                            'image_prompt' => '儿童绘本森林中，一只微笑的小狐狸，不要文字。',
                            'story_fact' => '小狐狸在森林里微笑。',
                            'animation_beats' => '0-2秒抬头，2-4秒微笑。',
                        ]],
                        'publish' => [
                            'title' => '小狐狸',
                            'description' => '小狐狸的故事',
                            'tags' => ['绘本'],
                        ],
                    ], JSON_UNESCAPED_UNICODE),
                ],
            ]],
            'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 1000],
        ], 200),
    ]);
    $user = makeStorybookUser(0.001);

    $this->actingAs($user, 'web')
        ->postJson('/user/animated-storybook-video/story-plan', [
            'script' => 'The fox smiled.',
        ])
        ->assertOk()
        ->assertJsonPath('code', 200);

    expect((float) $user->fresh()->wallet->balance)->toBeLessThan(0);
});
