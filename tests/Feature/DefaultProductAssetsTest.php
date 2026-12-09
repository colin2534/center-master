<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserPersonalInfo;
use App\Services\Workflow\DefaultProductAssets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DefaultProductAssetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_new_users_receive_defaults_and_custom_assets_are_preserved(): void
    {
        config()->set('app.internal_brand', true);
        Storage::fake('local');
        Storage::disk('local')->put('defaults/nuodun-product-assets.json', json_encode(['panorama' => '默认全景', 'motif' => '默认母题'], JSON_UNESCAPED_UNICODE));
        $user = User::create(['email' => 'asset-default@example.test', 'password' => 'password']);
        $this->assertSame('默认全景', UserPersonalInfo::where('user_id', $user->id)->where('type', '全景信息')->value('content'));
        $this->assertSame('默认母题', UserPersonalInfo::where('user_id', $user->id)->where('type', '核心母题')->value('content'));
        UserPersonalInfo::where('user_id', $user->id)->where('type', '全景信息')->update(['content' => '用户修改的全景']);
        app(DefaultProductAssets::class)->ensureFor($user->id);
        $this->assertSame('用户修改的全景', UserPersonalInfo::where('user_id', $user->id)->where('type', '全景信息')->value('content'));
        $this->assertSame(2, UserPersonalInfo::where('user_id', $user->id)->count());
    }

    public function test_other_brand_does_not_receive_nuodun_defaults(): void
    {
        config()->set('app.internal_brand', false);
        Storage::fake('local');
        Storage::disk('local')->put('defaults/nuodun-product-assets.json', json_encode(['panorama' => '默认全景', 'motif' => '默认母题'], JSON_UNESCAPED_UNICODE));
        $user = User::create(['email' => 'other-brand@example.test', 'password' => 'password']);
        $this->assertSame(0, UserPersonalInfo::where('user_id', $user->id)->count());
    }
}
