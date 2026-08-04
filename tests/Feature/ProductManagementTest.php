<?php

namespace Tests\Feature;

use App\Models\CopywritingDocument;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_manage_only_their_products(): void
    {
        $user = User::query()->create(['phone' => '13800990611']);
        $other = User::query()->create(['phone' => '13800990612']);
        $otherProduct = Product::query()->create(['user_id' => $other->id, 'name' => 'Other product']);

        $created = $this->actingAs($user, 'web')->postJson('/user/products', [
            'name' => '体验课',
            'description' => '面向儿童的英语体验课',
            'selling_points' => ['固定外教', '课后反馈'],
            'price_text' => '9.9 元体验',
            'conversion_action' => '私信领取试听',
        ])->assertOk()->json('data');

        $this->actingAs($user, 'web')->getJson('/user/products')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.name', '体验课');

        $this->actingAs($user, 'web')->putJson('/user/products/'.$created['id'], [
            'name' => '外教体验课',
            'status' => 'inactive',
        ])->assertOk()->assertJsonPath('data.name', '外教体验课');

        $this->actingAs($user, 'web')->putJson('/user/products/'.$otherProduct->id, [
            'name' => 'Forbidden',
        ])->assertNotFound();
    }

    public function test_referenced_product_cannot_be_deleted(): void
    {
        $user = User::query()->create(['phone' => '13800990613']);
        $product = Product::query()->create(['user_id' => $user->id, 'name' => '长期课程']);
        CopywritingDocument::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'title' => '课程文案',
            'content' => '正文',
            'status' => 'library',
        ]);

        $this->actingAs($user, 'web')->deleteJson('/user/products/'.$product->id)
            ->assertStatus(422);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }
}
