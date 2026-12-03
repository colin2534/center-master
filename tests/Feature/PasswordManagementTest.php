<?php

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('requires login and validates the current password for user changes', function () {
    $this->postJson('/user/password', ['current_password' => 'old', 'password' => 'new', 'password_confirmation' => 'new'])->assertJsonPath('status', 'need_login');
    $user = User::create(['email' => 'member@example.org', 'password' => 'old']);
    $this->actingAs($user, 'web')->postJson('/user/password', ['current_password' => 'wrong', 'password' => 'new', 'password_confirmation' => 'new'])->assertJsonPath('status', 'fail');
    expect(Hash::check('old', $user->fresh()->password))->toBeTrue();
    $this->postJson('/user/password', ['current_password' => 'old', 'password' => 'abc', 'password_confirmation' => 'abc'])->assertJsonPath('status', 'success');
    expect(Hash::check('abc', $user->fresh()->password))->toBeTrue();
});

it('lets an authenticated sms user set an initial password', function () {
    $user = User::create(['phone' => '13800138001']);
    $this->actingAs($user, 'web')->postJson('/user/password', ['password' => 'abc', 'password_confirmation' => 'abc'])->assertJsonPath('status', 'success');
    expect(Hash::check('abc', $user->fresh()->password))->toBeTrue();
});

it('requires the current admin password and allows a shorter replacement', function () {
    $admin = AdminUser::create(['name' => 'Admin', 'phone' => 'password-test', 'password' => 'old-password', 'status' => 1]);
    $this->actingAs($admin, 'admin')->postJson('/api/admin/password', ['current_password' => 'wrong', 'password' => 'abc', 'password_confirmation' => 'abc'])->assertJsonPath('status', 'fail');
    $this->postJson('/api/admin/password', ['current_password' => 'old-password', 'password' => 'abc', 'password_confirmation' => 'abc'])->assertJsonPath('status', 'success');
    expect(Hash::check('abc', $admin->fresh()->password))->toBeTrue();
    $this->postJson('/api/admin/logout');
    $this->postJson('/admin/login', ['account' => 'password-test', 'password' => 'abc'])->assertJsonPath('status', 'success');
});
