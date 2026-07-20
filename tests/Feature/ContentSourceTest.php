<?php

namespace Tests\Feature;

use App\Models\ContentMaterial;
use App\Models\ContentSource;
use App\Models\User;
use App\Models\UserWallet;
use App\Models\UserTransaction;
use App\Services\ContentMaterials\ContentMaterialBillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ContentSourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_add_and_sync_xiaohongshu_benchmark_account(): void
    {
        config()->set('services.tikhub.api_key', 'test-key');
        config()->set('services.tikhub.base_url', 'https://example.test');
        Http::fake([
            'example.test/api/v1/xiaohongshu/app_v2/get_user_info*' => Http::response([
                'code' => 200,
                'data' => ['data' => ['user_id' => 'xhs-user-1', 'nickname' => '绘本灵感站', 'avatar' => 'https://cdn.test/avatar.jpg', 'fans_count' => 2300]],
            ]),
            'example.test/api/v1/xiaohongshu/app_v2/get_user_posted_notes*' => Http::response([
                'code' => 200,
                'data' => ['data' => ['notes' => [[
                    'note_id' => 'note-1', 'display_title' => '一条对标笔记', 'desc' => '正文内容', 'type' => 'video',
                    'cover' => ['url' => 'https://cdn.test/cover.jpg'], 'liked_count' => 21, 'comment_count' => 3,
                ]]]],
            ]),
        ]);
        $user = $this->makeUser('13800990201');

        $response = $this->actingAs($user, 'web')->postJson('/user/content-sources', [
            'platform' => 'xiaohongshu',
            'source_url' => 'https://www.xiaohongshu.com/user/profile/example',
            'sync_frequency' => 'manual',
            'initial_limit' => 12,
        ]);

        $response->assertOk()->assertJsonPath('data.sync.success', true)->assertJsonPath('data.sync.count', 1);
        $this->assertDatabaseHas('content_sources', ['user_id' => $user->id, 'platform' => 'xiaohongshu', 'external_id' => 'xhs-user-1']);
        $this->assertDatabaseHas('content_materials', ['user_id' => $user->id, 'source_platform' => 'xiaohongshu', 'external_id' => 'note-1']);
        $this->assertDatabaseHas('user_transactions', ['user_id' => $user->id, 'transaction_type' => UserTransaction::TransactionType_ContentMaterial, 'price' => '0.5000']);
        $this->assertDatabaseHas('user_transactions', ['user_id' => $user->id, 'transaction_type' => UserTransaction::TransactionType_ContentMaterial, 'price' => '0.0200']);
    }

    public function test_duplicate_account_sync_refreshes_without_charging_material_fee_again(): void
    {
        config()->set('services.tikhub.api_key', 'test-key');
        config()->set('services.tikhub.base_url', 'https://example.test');
        Http::fake([
            'example.test/api/v1/xiaohongshu/app_v2/get_user_info*' => Http::response([
                'code' => 200,
                'data' => ['data' => ['user_id' => 'xhs-user-duplicate', 'nickname' => 'Benchmark']],
            ]),
            'example.test/api/v1/xiaohongshu/app_v2/get_user_posted_notes*' => Http::response([
                'code' => 200,
                'data' => ['data' => ['notes' => [[
                    'note_id' => 'note-duplicate',
                    'display_title' => 'Duplicate note',
                    'desc' => 'Original text',
                    'type' => 'normal',
                    'liked_count' => 21,
                ]]]],
            ]),
        ]);
        $user = $this->makeUser('13800990206');

        $create = $this->actingAs($user, 'web')->postJson('/user/content-sources', [
            'platform' => 'xiaohongshu',
            'source_url' => 'https://www.xiaohongshu.com/user/profile/example',
            'sync_frequency' => 'manual',
            'initial_limit' => 12,
        ]);

        $sourceId = (int) $create->json('data.item.id');

        $this->actingAs($user, 'web')->postJson("/user/content-sources/{$sourceId}/sync", ['limit' => 12])
            ->assertOk()
            ->assertJsonPath('data.count', 0)
            ->assertJsonPath('data.new_count', 0)
            ->assertJsonPath('data.updated_count', 1)
            ->assertJsonPath('data.fee', 0);

        $this->assertSame(1, ContentMaterial::query()->where('user_id', $user->id)->where('external_id', 'note-duplicate')->count());
        $this->assertSame(1, UserTransaction::query()
            ->where('user_id', $user->id)
            ->where('transaction_type', UserTransaction::TransactionType_ContentMaterial)
            ->where('price', '0.0200')
            ->count());
    }

    public function test_user_can_pause_only_own_benchmark_account(): void
    {
        $owner = $this->makeUser('13800990202');
        $other = $this->makeUser('13800990203');
        $source = ContentSource::query()->create([
            'user_id' => $owner->id, 'platform' => 'douyin', 'source_type' => 'account', 'name' => '账号', 'external_id' => 'MS4wExample', 'enabled' => true,
        ]);

        $this->actingAs($other, 'web')->putJson("/user/content-sources/{$source->id}", ['enabled' => false])->assertNotFound();
        $this->actingAs($owner, 'web')->putJson("/user/content-sources/{$source->id}", ['enabled' => false])
            ->assertOk()->assertJsonPath('data.enabled', false);
    }

    public function test_hot_trends_are_loaded_from_the_server_without_a_manual_sync_step(): void
    {
        config()->set('services.tikhub.api_key', 'test-key');
        config()->set('services.tikhub.base_url', 'https://example.test');
        Http::fake([
            'example.test/api/v1/douyin/web/fetch_hot_search_result*' => Http::response([
                'code' => 200,
                'data' => ['data' => ['word_list' => [[
                    'word' => '暑期亲子阅读', 'hot_value' => 99999, 'position' => 1,
                ]]]],
            ]),
        ]);

        $user = $this->makeUser('13800990204');
        $this->actingAs($user, 'web')->getJson('/user/content-trends?platform=douyin&list_type=hot&refresh=1')
            ->assertOk()
            ->assertJsonPath('data.items.0.title', '暑期亲子阅读')
            ->assertJsonPath('data.items.0.rank', 1);
    }

    public function test_material_billing_updates_wallet_and_transaction_history(): void
    {
        $user = $this->makeUser('13800990205');
        app(ContentMaterialBillingService::class)->chargeAccountAdd($user->id, 101);
        app(ContentMaterialBillingService::class)->chargeMaterialSync($user->id, 2, 101);
        app(ContentMaterialBillingService::class)->chargeTranscription($user->id, 501);

        $this->assertDatabaseHas('user_wallets', ['id' => $user->id, 'balance' => '9.4300', 'total_consumption' => '0.5700']);
        $this->assertSame(3, UserTransaction::query()->where('user_id', $user->id)->where('transaction_type', UserTransaction::TransactionType_ContentMaterial)->count());
    }

    private function makeUser(string $phone): User
    {
        $user = User::query()->create(['phone' => $phone, 'nick_name' => 'Benchmark User']);
        UserWallet::query()->updateOrCreate(['id' => $user->id], ['balance' => 10, 'total_consumption' => 0]);
        return $user;
    }
}
