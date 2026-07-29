<?php

use App\Models\AiApiIntegration;
use App\Models\User;
use App\Models\UserWallet;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function makeBatchedStorybookUser(): User
{
    $user = User::query()->create([
        'phone' => '136'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT),
        'nick_name' => 'Batched Storybook User',
    ]);

    UserWallet::query()->create([
        'id' => $user->id,
        'balance' => 20,
    ]);

    return $user;
}

function batchedStorybookAssets(): array
{
    return [
        'characters' => [[
            'id' => 'little-rabbit',
            'name' => '小兔子',
            'role' => '主角',
            'visual' => '白色小兔子，长耳朵，穿蓝色背带裤。',
            'personality' => '细心、勇敢。',
            'notes' => '所有镜头保持白色毛发和蓝色背带裤一致。',
        ]],
        'scenes' => [[
            'id' => 'rabbit-home',
            'name' => '兔子家',
            'visual' => '温暖明亮的木屋客厅，有窗户和木门。',
            'usage' => '第1至第8镜头。',
        ]],
        'props' => [],
        'costumes' => [[
            'id' => 'rabbit-overalls',
            'name' => '小兔子背带裤',
            'visual' => '蓝色牛仔背带裤。',
            'usage' => '小兔子所有镜头保持一致。',
        ]],
    ];
}

function batchedStorybookShot(int $id, string $english): array
{
    return [
        'id' => $id,
        'recommended_edit_duration' => 4,
        'english' => $english,
        'chinese' => "第{$id}句中文翻译。",
        'scene' => "兔子家的第{$id}个连续画面。",
        'emotion' => '专注',
        'linked_assets' => '小兔子、兔子家、小兔子背带裤',
        'image_prompt' => "高清儿童动画画面，第{$id}镜头的小兔子在兔子家中，保持蓝色背带裤一致，不要文字。",
        'story_fact' => "第{$id}镜头只发生当前句对应的动作，并延续上一镜状态。",
        'animation_beats' => "0-2秒完成第{$id}镜头动作，2-4秒自然停留，不推进后续剧情。",
    ];
}

it('plans long stories with a global request and context-preserving shot batches', function () {
    config([
        'ai_gateway.storybook_plan_batch_size' => 4,
        'ai_gateway.storybook_plan_model' => 'gpt-5.6-luna',
    ]);

    AiApiIntegration::query()->create([
        'category' => AiApiIntegration::CATEGORY_CHAT,
        'name' => 'Batched Planner',
        'provider' => 'test',
        'base_url' => 'https://planner.test/v1',
        'api_key' => 'test-key',
        'model' => 'gpt-5.6-luna',
        'endpoint_path' => '/chat/completions',
        'enabled' => true,
        'is_default' => true,
    ]);

    $lines = collect(range(1, 8))->map(fn (int $id) => "Bunny story line {$id}.")->all();
    $requests = [];

    Http::fake(function (Request $request) use (&$requests, $lines) {
        $input = json_decode((string) data_get($request->data(), 'messages.1.content'), true);
        $requests[] = $input;
        $mode = (string) ($input['mode'] ?? '');

        if ($mode === 'global_plan') {
            $content = [
                'assets' => batchedStorybookAssets(),
                'publish' => [
                    'title' => '细心的小兔子',
                    'description' => '小兔子认真观察并解决问题的儿童故事。',
                    'tags' => ['儿童故事', '英语启蒙'],
                ],
                'story_summary' => '小兔子在家中连续观察并完成八个动作。',
                'continuity_rules' => ['保持小兔子服装、房间布局和道具位置连续。'],
            ];
        } else {
            $start = (int) data_get($input, 'requested_range.start');
            $end = (int) data_get($input, 'requested_range.end');
            $content = [
                'shots' => collect(range($start, $end))
                    ->map(fn (int $id) => batchedStorybookShot($id, $lines[$id - 1]))
                    ->all(),
            ];
        }

        return Http::response([
            'choices' => [['message' => ['content' => json_encode($content, JSON_UNESCAPED_UNICODE)]]],
            'usage' => ['prompt_tokens' => 200, 'completion_tokens' => 100],
        ], 200);
    });

    $response = $this->actingAs(makeBatchedStorybookUser(), 'web')
        ->postJson('/user/animated-storybook-video/story-plan', [
            'script' => implode("\n", $lines),
            'style_anchor' => '高清儿童动画 IP 风格。',
        ]);

    $response->assertOk()
        ->assertJsonPath('code', 200)
        ->assertJsonCount(8, 'data.shots')
        ->assertJsonPath('data.shots.0.english', 'Bunny story line 1.')
        ->assertJsonPath('data.shots.7.english', 'Bunny story line 8.')
        ->assertJsonPath('data.assets.characters.0.name', '小兔子');

    expect($requests)->toHaveCount(3)
        ->and($requests[0]['mode'])->toBe('global_plan')
        ->and($requests[1]['mode'])->toBe('shot_batch')
        ->and($requests[1]['complete_script_lines'])->toHaveCount(8)
        ->and($requests[1]['requested_range'])->toBe(['start' => 1, 'end' => 4])
        ->and($requests[2]['complete_script_lines'])->toHaveCount(8)
        ->and($requests[2]['requested_range'])->toBe(['start' => 5, 'end' => 8])
        ->and($requests[2]['global_plan']['assets']['characters'][0]['name'])->toBe('小兔子')
        ->and($requests[2]['previous_shot_facts'])->toHaveCount(4)
        ->and($requests[2]['previous_shot_facts'][0])->toContain('第1镜头');
});
