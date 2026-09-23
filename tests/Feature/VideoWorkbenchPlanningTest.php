<?php

namespace Tests\Feature;

use App\Models\AiApiIntegration;
use App\Models\AiGatewayModelPolicy;
use App\Models\User;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
use Tests\TestCase;

class VideoWorkbenchPlanningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai_gateway.video_workbench_plan_model' => '',
            'ai_gateway.deepseek_api_key' => '',
        ]);
    }

    public function test_it_rebuilds_assets_and_shots_from_the_current_script(): void
    {
        $user = User::query()->create(['phone' => '13800990701']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
        $this->chatIntegration();

        Http::fake(['chat.example.test/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode([
                'condensed_script' => '小猫在公园寻找红气球。',
                'assets' => [
                    'characters' => [[
                        'name' => '小猫',
                        'description' => '一只焦急的小猫',
                        'visual' => '橘色短毛',
                        'style_anchor' => '统一卡通短视频质感，同一只橘色短毛小猫，同一体型和脸型',
                        'aliases' => ['猫咪'],
                    ]],
                    'scenes' => [['name' => '社区公园', 'description' => '白天的社区公园', 'visual' => '草地和步道']],
                    'props' => [['name' => '红气球', 'description' => '丢失的气球', 'visual' => '鲜红色圆形气球']],
                    'costumes' => [],
                ],
                'shots' => [[
                    'index' => 1, 'title' => '寻找气球', 'script_excerpt' => '小猫在公园寻找红气球。',
                    'summary' => '小猫寻找气球', 'duration' => 4, 'action_beats' => '小猫四处张望', 'dialogue' => '',
                    'shot_function' => '开场钩子',
                    'story_turn' => '从平静散步转为发现气球丢失',
                    'shot_size' => '中近景',
                    'camera_angle' => '平视',
                    'performance_action' => '小猫脚步停住，耳朵竖起，左右张望',
                    'sound_design' => '轻微风声，停顿后进入寻找节奏',
                    'generation_risk' => '低',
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
            ->assertJsonPath('data.assets.characters.0.style_anchor', '统一卡通短视频质感，同一只橘色短毛小猫，同一体型和脸型')
            ->assertJsonPath('data.assets.scenes.0.name', '社区公园')
            ->assertJsonPath('data.shots.0.linked_props.0', '红气球')
            ->assertJsonPath('data.shots.0.shot_function', '开场钩子')
            ->assertJsonPath('data.shots.0.story_turn', '从平静散步转为发现气球丢失')
            ->assertJsonPath('data.shots.0.shot_size', '中近景')
            ->assertJsonPath('data.shots.0.camera_angle', '平视')
            ->assertJsonPath('data.shots.0.performance_action', '小猫脚步停住，耳朵竖起，左右张望')
            ->assertJsonPath('data.shots.0.sound_design', '轻微风声，停顿后进入寻找节奏')
            ->assertJsonPath('data.shots.0.generation_risk', '低');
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

    public function test_timeout_status_retries_with_configured_fallback_model(): void
    {
        config(['ai_gateway.video_workbench_plan_fallback_model' => 'gemini-2.5-pro']);
        $user = User::query()->create(['phone' => '13800990703']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
        $this->chatIntegration();

        Http::fakeSequence('chat.example.test/*')
            ->push(['error' => ['message' => 'gateway timeout']], 504)
            ->push([
                'choices' => [['message' => ['content' => json_encode([
                    'condensed_script' => '灯神从神灯出现后变成凡人。',
                    'assets' => [
                        'characters' => [[
                            'name' => '灯神（烟雾形态）',
                            'description' => '蓝紫烟雾连接神灯的灯神',
                            'visual' => '只有上半身，华丽神仙服饰',
                            'style_anchor' => '奇幻轻喜剧质感，蓝紫烟雾身体，华丽精灵服饰',
                            'aliases' => ['灯神'],
                        ]],
                        'scenes' => [],
                        'props' => [],
                        'costumes' => [],
                    ],
                    'shots' => [[
                        'index' => 1,
                        'title' => '灯神出现',
                        'script_excerpt' => '灯神从神灯出现。',
                        'summary' => '灯神出现',
                        'duration' => 4,
                        'linked_characters' => ['灯神（烟雾形态）'],
                        'linked_scenes' => [],
                        'linked_props' => [],
                        'linked_costumes' => [],
                    ]],
                ], JSON_UNESCAPED_UNICODE)]]],
                'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 100],
            ], 200);

        $response = $this->actingAs($user, 'web')->postJson('/user/video-workbench/plan', [
            'mode' => 'lead-video',
            'title' => '灯神',
            'script' => '灯神从神灯出现后变成凡人。',
            'model' => 'plan-model',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.model', 'gemini-2.5-pro')
            ->assertJsonPath('data.assets.characters.0.style_anchor', '奇幻轻喜剧质感，蓝紫烟雾身体，华丽精灵服饰');
    }

    public function test_long_lead_video_script_uses_global_plan_and_coarser_shot_batches(): void
    {
        config(['ai_gateway.video_workbench_plan_batch_size' => 2]);
        $user = User::query()->create(['phone' => '13800990704']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
        $this->chatIntegration();

        $requests = [];
        Http::fake(function (Request $request) use (&$requests) {
            $input = json_decode((string) data_get($request->data(), 'messages.1.content'), true);
            $requests[] = $input;
            if (($input['mode'] ?? '') === 'global_plan') {
                return Http::response([
                    'choices' => [['message' => ['content' => json_encode([
                        'condensed_script' => '灯神短视频结构稿。',
                        'assets' => [
                            'characters' => [[
                                'name' => '灯神（烟雾形态）',
                                'description' => '蓝紫烟雾连接神灯的灯神',
                                'visual' => '只有上半身，华丽精灵服饰',
                                'style_anchor' => '奇幻轻喜剧广告质感，蓝紫烟雾身体，同一张脸',
                                'aliases' => ['灯神'],
                            ]],
                            'scenes' => [['name' => '沙漠', 'description' => '干燥沙漠', 'visual' => '金色沙丘']],
                            'props' => [['name' => '神灯', 'description' => '阿拉丁神灯', 'visual' => '金色旧灯']],
                            'costumes' => [],
                        ],
                        'story_summary' => '旅人遇到灯神并产生反转。',
                        'continuity_rules' => ['灯神前期保持烟雾连接神灯。'],
                    ], JSON_UNESCAPED_UNICODE)]]],
                    'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 100],
                ], 200);
            }

            $start = (int) data_get($input, 'requested_range.start');
            $shots = [[
                'index' => $start,
                'title' => "镜头 {$start}",
                'script_excerpt' => implode("\n", (array) data_get($input, 'requested_segments', [])),
                'summary' => "第 {$start} 段剧情",
                'duration' => 8,
                'shot_function' => '剧情推进',
                'story_turn' => "第 {$start} 镜状态变化",
                'shot_size' => '中近景',
                'camera_angle' => '平视',
                'shot_type' => 'performance',
                'speaker' => '',
                'emotion' => '自然',
                'voice_text' => '',
                'lip_sync_required' => false,
                'action_beats' => '自然动作',
                'performance_action' => '角色做出清楚动作',
                'camera_movement' => '缓慢推进',
                'transition_design' => '动作匹配',
                'sound_design' => '环境声克制',
                'generation_risk' => '低',
                'linked_characters' => ['灯神（烟雾形态）'],
                'linked_scenes' => ['沙漠'],
                'linked_props' => ['神灯'],
                'linked_costumes' => [],
                'frame_prompt' => "第 {$start} 镜首帧",
                'video_prompt' => "第 {$start} 镜 H3 全能参考提示词",
                'story_fact' => "第 {$start} 镜事实",
            ]];

            return Http::response([
                'choices' => [['message' => ['content' => json_encode(['shots' => $shots], JSON_UNESCAPED_UNICODE)]]],
                'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 100],
            ], 200);
        });

        $response = $this->actingAs($user, 'web')->postJson('/user/video-workbench/plan', [
            'mode' => 'lead-video',
            'title' => '灯神广告',
            'script' => implode("\n", array_fill(0, 30, '旅人拿起神灯，灯神出现，旅人说来杯，灯神跳舞，旅人生气，灯神解释。')),
            'model' => 'plan-model',
        ]);

        $response->assertOk()
            ->assertJsonCount(2, 'data.shots')
            ->assertJsonPath('data.shots.0.duration', 8)
            ->assertJsonPath('data.assets.characters.0.style_anchor', '奇幻轻喜剧广告质感，蓝紫烟雾身体，同一张脸');

        $this->assertCount(3, $requests);
        $this->assertSame('global_plan', $requests[0]['mode']);
        $this->assertSame('shot_batch', $requests[1]['mode']);
        $this->assertSame(['start' => 1, 'end' => 2], $requests[1]['requested_range']);
        $this->assertCount(2, $requests[1]['requested_segments']);
        $this->assertStringContainsString('灯神跳舞', $requests[1]['requested_segments'][0]);
    }

    public function test_prompt_splits_character_assets_by_visual_fact_state(): void
    {
        $method = new ReflectionMethod(\App\Services\VideoGeneration\VideoWorkbenchPlanningService::class, 'systemPrompt');
        $method->setAccessible(true);
        $prompt = $method->invoke(app(\App\Services\VideoGeneration\VideoWorkbenchPlanningService::class));

        $this->assertStringContainsString('视觉事实状态是否能用同一张四视图稳定表示', $prompt);
        $this->assertStringContainsString('灯神（烟雾形态）', $prompt);
        $this->assertStringContainsString('灯神（凡人形态）', $prompt);
        $this->assertStringContainsString('每个角色资产必须填写 style_anchor', $prompt);
        $this->assertStringContainsString('linked_characters 必须按当前镜头实际视觉形态引用准确资产名', $prompt);
        $this->assertStringContainsString('每个镜头 4-10 秒', $prompt);
        $this->assertStringContainsString('低于 4 秒的半句、停顿、表情反应不能独立成镜', $prompt);
        $this->assertStringContainsString('dialogue_lines', $prompt);
        $this->assertStringContainsString('最多 3 条', $prompt);
        $this->assertStringContainsString('旅人说“来杯....”随后灯神说“Sure.”', $prompt);
    }

    public function test_requested_plan_model_overrides_configured_default(): void
    {
        config([
            'ai_gateway.video_workbench_plan_model' => 'configured-model',
            'ai_gateway.video_workbench_plan_fallback_model' => '',
        ]);
        $user = User::query()->create(['phone' => '13800990705']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
        $this->chatIntegration();

        $requestedModels = [];
        Http::fake(function (Request $request) use (&$requestedModels) {
            $requestedModels[] = data_get($request->data(), 'model');

            return Http::response([
                'choices' => [['message' => ['content' => json_encode([
                    'condensed_script' => '旅人拿起神灯。',
                    'assets' => [
                        'characters' => [['name' => '旅人', 'description' => '沙漠旅人', 'visual' => '疲惫', 'style_anchor' => '真人广告质感']],
                        'scenes' => [['name' => '沙漠', 'description' => '沙漠', 'visual' => '沙丘']],
                        'props' => [['name' => '神灯', 'description' => '神灯', 'visual' => '金色旧灯']],
                        'costumes' => [],
                    ],
                    'shots' => [[
                        'index' => 1,
                        'title' => '拿起神灯',
                        'script_excerpt' => '旅人拿起神灯。',
                        'summary' => '旅人拿起神灯',
                        'duration' => 4,
                        'linked_characters' => ['旅人'],
                        'linked_scenes' => ['沙漠'],
                        'linked_props' => ['神灯'],
                        'linked_costumes' => [],
                    ]],
                ], JSON_UNESCAPED_UNICODE)]]],
                'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 100],
            ]);
        });

        $this->actingAs($user, 'web')->postJson('/user/video-workbench/plan', [
            'mode' => 'lead-video',
            'title' => '神灯',
            'script' => '旅人拿起神灯。',
            'model' => 'user-selected-model',
        ])->assertOk()
            ->assertJsonPath('data.model', 'user-selected-model');

        $this->assertSame(['user-selected-model'], $requestedModels);
    }

    public function test_minimax_official_plan_model_uses_minimax_endpoint_without_yunwu_key(): void
    {
        config([
            'ai_gateway.minimax_api_key' => 'minimax-secret',
            'ai_gateway.minimax_base_url' => 'https://minimax.example.test/v1',
            'ai_gateway.minimax_chat_model' => 'MiniMax-M2.7',
            'ai_gateway.video_workbench_plan_fallback_model' => '',
            'ai_gateway.yunwu_api_key' => '',
        ]);
        $user = User::query()->create(['phone' => '13800990706']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);

        Http::fake([
            'minimax.example.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => json_encode([
                    'condensed_script' => '旅人拿起神灯。',
                    'assets' => [
                        'characters' => [['name' => '旅人', 'description' => '沙漠旅人', 'visual' => '疲惫', 'style_anchor' => '真人广告质感']],
                        'scenes' => [['name' => '沙漠', 'description' => '沙漠', 'visual' => '沙丘']],
                        'props' => [['name' => '神灯', 'description' => '神灯', 'visual' => '金色旧灯']],
                        'costumes' => [],
                    ],
                    'shots' => [[
                        'index' => 1,
                        'title' => '拿起神灯',
                        'script_excerpt' => '旅人拿起神灯。',
                        'summary' => '旅人拿起神灯',
                        'duration' => 4,
                        'linked_characters' => ['旅人'],
                        'linked_scenes' => ['沙漠'],
                        'linked_props' => ['神灯'],
                        'linked_costumes' => [],
                    ]],
                ], JSON_UNESCAPED_UNICODE)]]],
                'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 100],
            ]),
        ]);

        $this->actingAs($user, 'web')->postJson('/user/video-workbench/plan', [
            'mode' => 'lead-video',
            'title' => '神灯',
            'script' => '旅人拿起神灯。',
            'model' => 'MiniMax-M2.7',
        ])->assertOk()
            ->assertJsonPath('data.model', 'MiniMax-M2.7');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://minimax.example.test/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer minimax-secret')
            && data_get($request->data(), 'model') === 'MiniMax-M2.7');
    }

    public function test_over_fragmented_ai_shots_are_coalesced_to_production_shots(): void
    {
        $method = new ReflectionMethod(\App\Services\VideoGeneration\VideoWorkbenchPlanningService::class, 'normalize');
        $method->setAccessible(true);
        $shots = [];
        for ($i = 1; $i <= 32; $i++) {
            $shots[] = [
                'index' => $i,
                'title' => "碎镜头 {$i}",
                'script_excerpt' => "第 {$i} 个半句或反应。",
                'summary' => "第 {$i} 个反应",
                'duration' => 2,
                'shot_type' => $i % 3 === 0 ? 'dialogue' : 'performance',
                'speaker' => $i % 3 === 0 ? '旅人' : '',
                'dialogue' => $i % 3 === 0 ? '这是一句连续台词' : '',
                'voice_text' => $i % 3 === 0 ? '这是一句连续台词' : '',
                'linked_characters' => ['旅人'],
                'linked_scenes' => ['沙漠'],
                'linked_props' => [],
                'linked_costumes' => [],
            ];
        }

        $result = $method->invoke(app(\App\Services\VideoGeneration\VideoWorkbenchPlanningService::class), [
            'condensed_script' => '旅人在沙漠遇到神灯。',
            'assets' => [
                'characters' => [['name' => '旅人', 'description' => '沙漠旅人', 'visual' => '疲惫', 'style_anchor' => '真人广告质感']],
                'scenes' => [['name' => '沙漠', 'description' => '沙漠', 'visual' => '沙丘']],
                'props' => [],
                'costumes' => [],
            ],
            'shots' => $shots,
        ], 10);

        $this->assertLessThanOrEqual(12, count($result['shots']));
        $this->assertGreaterThanOrEqual(6, count($result['shots']));
        foreach ($result['shots'] as $index => $shot) {
            $this->assertSame($index + 1, $shot['index']);
            $this->assertGreaterThanOrEqual(4, $shot['duration']);
            $this->assertLessThanOrEqual(10, $shot['duration']);
        }
        $this->assertStringContainsString('第 1 个半句或反应', $result['shots'][0]['script_excerpt']);
    }

    public function test_dialogue_lines_preserve_multiple_speakers_in_one_shot(): void
    {
        $method = new ReflectionMethod(\App\Services\VideoGeneration\VideoWorkbenchPlanningService::class, 'normalize');
        $method->setAccessible(true);

        $result = $method->invoke(app(\App\Services\VideoGeneration\VideoWorkbenchPlanningService::class), [
            'condensed_script' => '旅人和灯神误会来杯奶茶梗。',
            'assets' => [
                'characters' => [
                    ['name' => '旅人', 'description' => '疲惫旅人', 'visual' => '口渴', 'style_anchor' => '真人广告质感'],
                    ['name' => '灯神（烟雾形态）', 'description' => '烟雾灯神', 'visual' => '蓝紫烟雾', 'style_anchor' => '奇幻广告质感'],
                ],
                'scenes' => [['name' => '沙漠', 'description' => '沙漠', 'visual' => '沙丘']],
                'props' => [['name' => '神灯', 'description' => '神灯', 'visual' => '金色旧灯']],
                'costumes' => [],
            ],
            'shots' => [[
                'title' => '来杯误会',
                'script_excerpt' => '旅人说“来杯....”，灯神秒懂说“Sure.”',
                'summary' => '旅人半句被灯神误会',
                'duration' => 6,
                'shot_type' => 'dialogue',
                'dialogue_lines' => [
                    ['speaker' => '旅人', 'emotion' => '虚弱、试探', 'text' => '来杯....', 'voice_text' => '[气声] 来杯....'],
                    ['speaker' => '灯神（烟雾形态）', 'emotion' => '自信、秒懂', 'text' => 'Sure.', 'voice_text' => '[强调] Sure.'],
                    ['speaker' => '旅人', 'emotion' => '错愕', 'text' => '让你摇了吗？', 'voice_text' => '[生气] 让你摇了吗？'],
                    ['speaker' => '灯神（烟雾形态）', 'emotion' => '补充', 'text' => '多余第四句', 'voice_text' => '[强调] 多余第四句'],
                ],
                'linked_characters' => ['旅人', '灯神（烟雾形态）'],
                'linked_scenes' => ['沙漠'],
                'linked_props' => ['神灯'],
                'linked_costumes' => [],
            ]],
        ], 8);

        $this->assertSame('dialogue', $result['shots'][0]['shot_type']);
        $this->assertCount(3, $result['shots'][0]['dialogue_lines']);
        $this->assertSame('来杯....', $result['shots'][0]['dialogue_lines'][0]['text']);
        $this->assertSame('Sure.', $result['shots'][0]['dialogue_lines'][1]['text']);
    }

    public function test_inline_speaker_dialogue_is_split_into_voice_lines(): void
    {
        $method = new ReflectionMethod(\App\Services\VideoGeneration\VideoWorkbenchPlanningService::class, 'normalize');
        $method->setAccessible(true);

        $result = $method->invoke(app(\App\Services\VideoGeneration\VideoWorkbenchPlanningService::class), [
            'condensed_script' => '旅人和灯神误会来杯奶茶梗。',
            'assets' => [
                'characters' => [
                    ['name' => '旅人', 'description' => '疲惫旅人', 'visual' => '口渴', 'style_anchor' => '真人广告质感'],
                    ['name' => '灯神（烟雾形态）', 'description' => '烟雾灯神', 'visual' => '蓝紫烟雾', 'style_anchor' => '奇幻广告质感'],
                ],
                'scenes' => [['name' => '沙漠', 'description' => '沙漠', 'visual' => '沙丘']],
                'props' => [],
                'costumes' => [],
            ],
            'shots' => [[
                'title' => '来杯误会',
                'script_excerpt' => '旅人开口要水，灯神误会成来杯奶茶。',
                'summary' => '旅人半句被灯神误会',
                'duration' => 6,
                'shot_type' => 'dialogue',
                'dialogue' => '旅人：来杯....? 灯神：Sure.',
                'linked_characters' => ['旅人', '灯神（烟雾形态）'],
                'linked_scenes' => ['沙漠'],
                'linked_props' => [],
                'linked_costumes' => [],
            ]],
        ], 8);

        $this->assertCount(2, $result['shots'][0]['dialogue_lines']);
        $this->assertSame('旅人', $result['shots'][0]['dialogue_lines'][0]['speaker']);
        $this->assertSame('来杯....?', $result['shots'][0]['dialogue_lines'][0]['text']);
        $this->assertSame('灯神（烟雾形态）', $result['shots'][0]['dialogue_lines'][1]['speaker']);
        $this->assertSame('Sure.', $result['shots'][0]['dialogue_lines'][1]['text']);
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
