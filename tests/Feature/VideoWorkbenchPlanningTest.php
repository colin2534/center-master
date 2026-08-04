<?php

namespace Tests\Feature;

use App\Models\AiApiIntegration;
use App\Models\AiGatewayModelPolicy;
use App\Models\User;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VideoWorkbenchPlanningTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_rebuilds_assets_and_shots_from_the_current_script(): void
    {
        $user = User::query()->create(['phone' => '13800990701']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
        $this->chatIntegration();

        Http::fake(['chat.example.test/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode([
                'condensed_script' => '小猫在公园寻找红气球。',
                'assets' => [
                    'characters' => [['name' => '小猫', 'description' => '一只焦急的小猫', 'visual' => '橘色短毛', 'aliases' => ['猫咪']]],
                    'scenes' => [['name' => '社区公园', 'description' => '白天的社区公园', 'visual' => '草地和步道']],
                    'props' => [['name' => '红气球', 'description' => '丢失的气球', 'visual' => '鲜红色圆形气球']],
                    'costumes' => [],
                ],
                'shots' => [[
                    'index' => 1, 'title' => '寻找气球', 'script_excerpt' => '小猫在公园寻找红气球。',
                    'summary' => '小猫寻找气球', 'duration' => 4, 'action_beats' => '小猫四处张望', 'dialogue' => '',
                    'linked_characters' => ['小猫'], 'linked_scenes' => ['社区公园'], 'linked_props' => ['红气球'],
                    'linked_costumes' => [], 'frame_prompt' => '小猫在社区公园寻找红气球', 'video_prompt' => '小猫缓慢四处张望',
                ]],
            ], JSON_UNESCAPED_UNICODE)]]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 100],
        ])]);

        $response = $this->actingAs($user, 'web')->postJson('/user/video-workbench/plan', [
            'mode' => 'lead-video', 'title' => '寻找气球', 'script' => '小猫在公园寻找红气球。',
            'visual_style' => '真人写实', 'content_style' => '轻剧情', 'model' => 'plan-model',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.assets.characters.0.name', '小猫')
            ->assertJsonPath('data.assets.scenes.0.name', '社区公园')
            ->assertJsonPath('data.shots.0.linked_props.0', '红气球');
        $this->assertDatabaseHas('user_transactions', [
            'user_id' => $user->id,
            'transaction_type' => UserTransaction::TransactionType_AiGateway,
        ]);
    }

    public function test_failed_or_invalid_ai_result_does_not_charge(): void
    {
        $user = User::query()->create(['phone' => '13800990702']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
        $this->chatIntegration();
        Http::fake(['chat.example.test/*' => Http::response([
            'choices' => [['message' => ['content' => '{"assets":{},"shots":[]}']]],
        ])]);

        $this->actingAs($user, 'web')->postJson('/user/video-workbench/plan', [
            'mode' => 'lead-video', 'title' => '测试', 'script' => '这是一段需要拆解的完整测试脚本。',
            'model' => 'plan-model',
        ])->assertStatus(422);

        $this->assertSame(0, UserTransaction::query()->where('user_id', $user->id)->count());
    }

    private function chatIntegration(): void
    {
        AiApiIntegration::query()->create([
            'category' => 'chat', 'name' => 'Chat', 'provider' => 'compatible',
            'base_url' => 'https://chat.example.test/v1', 'api_key' => 'secret',
            'model' => 'plan-model', 'endpoint_path' => '/chat/completions',
            'enabled' => true, 'is_default' => true,
        ]);
        AiGatewayModelPolicy::query()->create([
            'model' => 'plan-model', 'provider' => 'compatible', 'upstream_model' => 'plan-model',
            'type' => 'chat', 'enabled' => true, 'request_price' => 0.02, 'billing_multiplier' => 2,
        ]);
    }
}
