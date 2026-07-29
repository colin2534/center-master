<?php

use App\Models\AiGatewayUserLimit;
use App\Models\PlatformApiKey;
use App\Models\User;
use App\Models\UserWallet;

function makeXhsAssistantUser(string $phone = '13800660001'): array
{
    $user = User::query()->create([
        'phone' => $phone,
        'nick_name' => 'XHS Assistant User',
    ]);
    UserWallet::query()->create([
        'id' => $user->id,
        'balance' => 12.34,
    ]);

    $plainKey = 'sk-platform-xhs-assistant-test';
    PlatformApiKey::query()->create([
        'user_id' => $user->id,
        'name' => 'XHS Assistant',
        'key_prefix' => PlatformApiKey::prefixFor($plainKey),
        'key_hash' => PlatformApiKey::hashPlainKey($plainKey),
        'status' => 'active',
    ]);

    return [$user, $plainKey];
}

it('returns the authorized platform account used by the local xhs assistant', function () {
    [$user, $plainKey] = makeXhsAssistantUser();
    AiGatewayUserLimit::ensureForUser((int) $user->id)
        ->forceFill(['xhs_assistant_expires_at' => now()->addDays(20)])
        ->save();

    $this->withToken($plainKey)
        ->getJson('/v1/xhs-assistant/profile')
        ->assertOk()
        ->assertJsonPath('data.user_id', $user->id)
        ->assertJsonPath('data.display_name', 'XHS Assistant User')
        ->assertJsonPath('data.balance', 12.34)
        ->assertJsonPath('data.permission_status', 'active')
        ->assertJsonPath('data.subscription.active', true)
        ->assertJsonPath('data.capabilities.ai_rewrite', true)
        ->assertJsonPath('data.capabilities.image_edit', true);
});

it('requires a paid xhs assistant subscription', function () {
    [$user, $plainKey] = makeXhsAssistantUser('13800660002');
    AiGatewayUserLimit::ensureForUser((int) $user->id);

    $this->withToken($plainKey)
        ->getJson('/v1/xhs-assistant/profile')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'subscription_required');
});

it('rejects an invalid xhs assistant platform key', function () {
    $this->withToken('invalid-platform-key')
        ->getJson('/v1/xhs-assistant/profile')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'invalid_api_key');
});

it('purchases 30 days of access from the website wallet', function () {
    config([
        'xhs_assistant.monthly_price' => 15,
        'xhs_assistant.duration_days' => 30,
    ]);
    [$user] = makeXhsAssistantUser('13800660003');
    $user->wallet()->update(['balance' => 20]);

    $this->actingAs($user, 'web')
        ->postJson('/user/xhs-assistant/subscription')
        ->assertOk()
        ->assertJsonPath('data.price', 15)
        ->assertJsonPath('data.active', true);

    expect((float) $user->fresh()->wallet->balance)->toBe(5.0);
    expect(AiGatewayUserLimit::ensureForUser((int) $user->id)->xhs_assistant_expires_at->isFuture())->toBeTrue();
});

it('issues a dedicated assistant authorization key only to paid members', function () {
    [$user] = makeXhsAssistantUser('13800660004');
    AiGatewayUserLimit::ensureForUser((int) $user->id)
        ->forceFill(['xhs_assistant_expires_at' => now()->addDays(30)])
        ->save();

    $this->actingAs($user, 'web')
        ->postJson('/user/xhs-assistant/authorization')
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonStructure(['data' => ['authorization_key', 'platform_url']]);

    $key = PlatformApiKey::query()
        ->where('user_id', $user->id)
        ->where('name', '小红书助手专用授权')
        ->firstOrFail();

    expect($key->allowed_models)->toBe(['gpt-5.5', 'gemini-2.5-pro', 'gpt-image-2']);
});

it('does not issue an assistant authorization key before membership purchase', function () {
    [$user] = makeXhsAssistantUser('13800660005');

    $this->actingAs($user, 'web')
        ->postJson('/user/xhs-assistant/authorization')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'subscription_required');
});
