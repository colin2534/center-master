<?php

use App\Models\PlatformApiKey;
use App\Models\User;
use App\Models\UserWallet;

it('returns the JobClaw account for an active platform API key', function () {
    $user = User::query()->create([
        'phone' => '13800990001',
        'nick_name' => 'JobClaw User',
    ]);
    UserWallet::query()->create([
        'id' => $user->id,
        'balance' => 28.375,
    ]);

    $plainKey = 'sk-platform-jobclaw-test';
    PlatformApiKey::query()->create([
        'user_id' => $user->id,
        'name' => 'JobClaw',
        'key_prefix' => PlatformApiKey::prefixFor($plainKey),
        'key_hash' => PlatformApiKey::hashPlainKey($plainKey),
        'status' => 'active',
    ]);

    $this->withToken($plainKey)
        ->getJson('/plugin/me')
        ->assertOk()
        ->assertJsonPath('user_id', (string) $user->id)
        ->assertJsonPath('masked_phone', '138****0001')
        ->assertJsonPath('balance', 28.375)
        ->assertJsonPath('apply_quota', 0)
        ->assertJsonPath('trial_remaining', 3)
        ->assertJsonPath('api_base_url', url('/v1'))
        ->assertJsonPath('recharge_url', url('/user').'#/ai/workflow/recharge');
});

it('rejects an invalid API key on the JobClaw account endpoint', function () {
    $this->withToken('invalid-key')
        ->getJson('/plugin/me')
        ->assertUnauthorized()
        ->assertJsonPath('error', 'invalid_api_key');
});
