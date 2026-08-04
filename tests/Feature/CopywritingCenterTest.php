<?php

namespace Tests\Feature;

use App\Models\ContentMaterial;
use App\Models\CopywritingDocument;
use App\Models\AiApiIntegration;
use App\Models\AiGatewayModelPolicy;
use App\Models\Product;
use App\Models\User;
use App\Models\UserPersonalInfo;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CopywritingCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_keeps_user_product_and_ordered_material_sources(): void
    {
        $user = User::query()->create(['phone' => '13800990601', 'nick_name' => 'Copy User']);
        $product = Product::query()->create([
            'user_id' => $user->id,
            'name' => '外教英语体验课',
            'selling_points' => ['固定外教', '微信内上课'],
            'status' => 'active',
        ]);
        $first = $this->material($user, '第一条素材', '第一段原文');
        $second = $this->material($user, '第二条素材', '第二段原文');

        $document = CopywritingDocument::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'knowledge_asset_ids' => [11, 12],
            'title' => '测试文案',
            'content' => '可直接创作使用的正文',
            'source_content_snapshot' => [
                ['material_id' => $second->id, 'content' => '第二段原文'],
                ['material_id' => $first->id, 'content' => '第一段原文'],
            ],
            'generation_mode' => 'manual',
            'status' => 'library',
        ]);
        $document->materials()->attach([
            $second->id => ['position' => 0],
            $first->id => ['position' => 1],
        ]);

        $this->assertSame($user->id, $document->user->id);
        $this->assertSame($product->id, $document->product->id);
        $this->assertSame([$second->id, $first->id], $document->materials()->pluck('content_materials.id')->all());
        $this->assertSame([11, 12], $document->fresh()->knowledge_asset_ids);
        $this->assertSame('第二段原文', $document->fresh()->source_content_snapshot[0]['content']);
    }

    public function test_direct_import_prefers_cleaned_transcript_and_is_idempotent(): void
    {
        $user = User::query()->create(['phone' => '13800990602']);
        $material = $this->material($user, '原始标题', '原始简介');
        $material->forceFill([
            'transcript' => '原始转录',
            'cleaned_text' => '清洗后的可用文案',
        ])->save();

        $first = $this->actingAs($user, 'web')->postJson('/user/copywriting-documents/direct-import', [
            'material_id' => $material->id,
        ])->assertOk();
        $second = $this->actingAs($user, 'web')->postJson('/user/copywriting-documents/direct-import', [
            'material_id' => $material->id,
        ])->assertOk();

        $first->assertJsonPath('data.document.content', '清洗后的可用文案');
        $second->assertJsonPath('data.reused', true);
        $this->assertSame(1, CopywritingDocument::query()->count());
        $this->assertDatabaseHas('copywriting_documents', [
            'user_id' => $user->id,
            'generation_mode' => 'direct',
            'status' => 'library',
        ]);
    }

    public function test_library_index_can_be_limited_to_ready_copywriting(): void
    {
        $user = User::query()->create(['phone' => '13800990608']);
        CopywritingDocument::query()->create([
            'user_id' => $user->id,
            'title' => '可用于视频创作的文案',
            'content' => '已经人工审核的正文',
            'generation_mode' => 'manual',
            'status' => 'library',
        ]);
        CopywritingDocument::query()->create([
            'user_id' => $user->id,
            'title' => '尚未审核的草稿',
            'content' => '仍需修改的正文',
            'generation_mode' => 'manual',
            'status' => 'draft',
        ]);

        $response = $this->actingAs($user, 'web')
            ->getJson('/user/copywriting-documents?status=library&per_page=100');

        $response->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', '可用于视频创作的文案')
            ->assertJsonPath('data.items.0.status', 'library');
    }

    public function test_options_include_only_owned_library_materials_assets_and_active_products(): void
    {
        $user = User::query()->create(['phone' => '13800990603']);
        $other = User::query()->create(['phone' => '13800990604']);
        $library = $this->material($user, '可选素材', '正文');
        $inbox = $this->material($user, '待审核素材', '正文');
        $inbox->forceFill(['status' => 'inbox'])->save();
        $this->material($other, '他人素材', '正文');
        Product::query()->create(['user_id' => $user->id, 'name' => '启用商品', 'status' => 'active']);
        Product::query()->create(['user_id' => $user->id, 'name' => '停用商品', 'status' => 'inactive']);
        UserPersonalInfo::query()->create([
            'user_id' => $user->id,
            'type' => '全景信息',
            'title' => '产品全景',
            'content' => '产品知识内容',
        ]);

        $response = $this->actingAs($user, 'web')->getJson('/user/copywriting-documents/options');

        $response->assertOk()
            ->assertJsonCount(1, 'data.materials')
            ->assertJsonPath('data.materials.0.id', $library->id)
            ->assertJsonCount(1, 'data.products')
            ->assertJsonPath('data.products.0.name', '启用商品')
            ->assertJsonCount(1, 'data.knowledge_assets');
    }

    public function test_ai_generation_creates_a_draft_and_charges_only_after_valid_result(): void
    {
        config()->set('ai_gateway.model_catalog', [[
            'model' => 'copy-model', 'label' => '文案模型', 'type' => 'chat', 'visible' => true, 'default' => true,
        ]]);
        $user = User::query()->create(['phone' => '13800990605']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
        $material = $this->material($user, '参考素材', '经过市场验证的内容结构');
        AiApiIntegration::query()->create([
            'category' => 'chat', 'name' => 'Chat', 'provider' => 'compatible',
            'base_url' => 'https://chat.example.test/v1', 'api_key' => 'secret',
            'model' => 'copy-model', 'endpoint_path' => '/chat/completions',
            'enabled' => true, 'is_default' => true,
        ]);
        AiGatewayModelPolicy::query()->create([
            'model' => 'copy-model', 'provider' => 'compatible', 'upstream_model' => 'copy-model',
            'type' => 'chat', 'enabled' => true, 'request_price' => 0.02, 'billing_multiplier' => 2,
        ]);
        Http::fake([
            'chat.example.test/*' => Http::response([
                'choices' => [['message' => ['content' => json_encode([
                    'title' => '原创标题', 'content' => '这是一段重新组织后的原创文案。',
                ], JSON_UNESCAPED_UNICODE)]]],
                'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50],
            ]),
        ]);

        $response = $this->actingAs($user, 'web')->postJson('/user/copywriting-documents/generate', [
            'material_ids' => [$material->id], 'platform' => 'douyin', 'category' => '英语教育',
            'target_length' => 300, 'model' => 'copy-model', 'generation_instruction' => '保留结构，改写表达',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.title', '原创标题')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.generation_mode', 'ai_rewrite');
        $this->assertDatabaseHas('user_transactions', [
            'user_id' => $user->id, 'transaction_type' => UserTransaction::TransactionType_AiGateway,
        ]);
    }

    public function test_failed_ai_generation_does_not_charge_or_create_a_draft(): void
    {
        config()->set('ai_gateway.model_catalog', [[
            'model' => 'copy-model', 'label' => '文案模型', 'type' => 'chat', 'visible' => true,
        ]]);
        $user = User::query()->create(['phone' => '13800990606']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
        $material = $this->material($user, '参考素材', '正文');
        AiApiIntegration::query()->create([
            'category' => 'chat', 'name' => 'Chat', 'provider' => 'compatible',
            'base_url' => 'https://chat.example.test/v1', 'api_key' => 'secret',
            'model' => 'copy-model', 'endpoint_path' => '/chat/completions',
            'enabled' => true, 'is_default' => true,
        ]);
        AiGatewayModelPolicy::query()->create([
            'model' => 'copy-model', 'provider' => 'compatible', 'upstream_model' => 'copy-model',
            'type' => 'chat', 'enabled' => true, 'request_price' => 0.02, 'billing_multiplier' => 2,
        ]);
        Http::fake(['chat.example.test/*' => Http::response(['message' => 'failed'], 500)]);

        $this->actingAs($user, 'web')->postJson('/user/copywriting-documents/generate', [
            'material_ids' => [$material->id], 'platform' => 'douyin', 'model' => 'copy-model',
        ])->assertStatus(422);

        $this->assertSame(0, UserTransaction::query()->where('user_id', $user->id)->count());
        $this->assertSame(0, CopywritingDocument::query()->where('user_id', $user->id)->count());
    }

    public function test_connection_failure_returns_a_readable_error_without_charging(): void
    {
        config()->set('ai_gateway.model_catalog', [[
            'model' => 'copy-model', 'label' => 'Copy model', 'type' => 'chat', 'visible' => true,
        ]]);
        $user = User::query()->create(['phone' => '13800990607']);
        UserWallet::query()->create(['id' => $user->id, 'balance' => 10]);
        $material = $this->material($user, 'Source material', 'Source content');
        AiApiIntegration::query()->create([
            'category' => 'chat', 'name' => 'Chat', 'provider' => 'compatible',
            'base_url' => 'https://chat.example.test/v1', 'api_key' => 'secret',
            'model' => 'copy-model', 'endpoint_path' => '/chat/completions',
            'enabled' => true, 'is_default' => true,
        ]);
        AiGatewayModelPolicy::query()->create([
            'model' => 'copy-model', 'provider' => 'compatible', 'upstream_model' => 'copy-model',
            'type' => 'chat', 'enabled' => true, 'request_price' => 0.02, 'billing_multiplier' => 2,
        ]);
        Http::fake(['chat.example.test/*' => Http::failedConnection()]);

        $response = $this->actingAs($user, 'web')->postJson('/user/copywriting-documents/generate', [
            'material_ids' => [$material->id], 'platform' => 'douyin', 'model' => 'copy-model',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', 'fail')
            ->assertJsonPath('message', 'AI 文案服务连接超时，请稍后重试；本次不会扣费。');
        $this->assertSame(0, UserTransaction::query()->where('user_id', $user->id)->count());
        $this->assertSame(0, CopywritingDocument::query()->where('user_id', $user->id)->count());
    }

    private function material(User $user, string $title, string $text): ContentMaterial
    {
        return ContentMaterial::query()->create([
            'user_id' => $user->id,
            'source_platform' => 'douyin',
            'source_method' => 'benchmark_account',
            'content_type' => 'video',
            'status' => 'library',
            'title' => $title,
            'original_text' => $text,
        ]);
    }
}
