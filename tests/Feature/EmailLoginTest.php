<?php

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

it('only allows an authenticated administrator to create an email account', function () {
    $data = ['email' => 'member@example.org', 'password' => 'correct-horse-2026'];
    $this->postJson('/api/admin/users', $data)->assertJsonPath('status', 'need_login');
    $admin = AdminUser::create(['name' => 'Admin', 'phone' => 'admin-test', 'password' => 'password', 'status' => 1]);
    $this->actingAs($admin, 'admin')->postJson('/api/admin/users', $data)->assertOk()->assertJsonPath('status', 'success');
    $user = User::where('email', $data['email'])->firstOrFail();
    expect(Hash::check($data['password'], $user->password))->toBeTrue();
    expect($user->wallet)->not->toBeNull();
    $this->postJson('/api/admin/users', $data)->assertStatus(422);
});

it('authenticates with a correct password and refuses an incorrect password', function () {
    $user = User::create(['email' => 'member@example.org', 'password' => 'correct-horse-2026']);
    $this->postJson('/user/email-login', ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertJsonPath('status', 'fail');
    expect(Auth::guard('web')->check())->toBeFalse();
    $this->postJson('/user/email-login', ['email' => $user->email, 'password' => 'correct-horse-2026'])
        ->assertJsonPath('status', 'success');
    $this->assertAuthenticatedAs($user, 'web');
});

it('blocks external payment and cross-site changes in internal mode', function () {
    config(['app.internal_brand' => true, 'app.url' => 'https://ai.ndjykj.com']);
    $this->postJson('/order/pay', [])->assertNotFound();
    $this->postJson('/user/animated-storybook-video/shot-upscale', [])->assertStatus(503)
        ->assertJsonPath('msg', '视频超分服务尚未配置，请联系管理员。');
    $this->withHeader('Origin', 'https://example.org')
        ->postJson('/user/email-login', ['email' => 'test@example.org', 'password' => 'test-password'])
        ->assertForbidden();
});
