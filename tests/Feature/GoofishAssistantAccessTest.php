<?php

use App\Models\AiGatewayUserLimit;
use App\Models\GoofishAssistantDevice;
use App\Models\User;
use App\Models\UserWallet;

function makeGoofishAssistantUser(string $phone = '13800770001', float $balance = 50): User
{
    $user = User::query()->create(['phone' => $phone, 'nick_name' => 'Goofish User']);
    UserWallet::query()->create(['id' => $user->id, 'balance' => $balance]);

    return $user;
}

it('redirects a guest plugin login to the website and preserves the device code', function () {
    $this->get('/user/goofish-assistant/authorize?code=ABCD1234')
        ->assertRedirect('/user#/marketing/goofish-assistant?connect=1&code=ABCD1234');
});

it('starts plugin login at the membership page with automatic device connection', function () {
    $session = $this->postJson('/v1/goofish-assistant/device-sessions', [
        'device_id' => 'login-flow-device', 'device_name' => 'Login PC',
    ])->assertCreated()->json('data');
    expect($session['authorization_url'])->toEndWith('/user#/marketing/goofish-assistant?connect=1&code='.$session['user_code']);
});

it('links an unopened plugin session directly to membership and keeps its authorization code', function () {
    $user = makeGoofishAssistantUser('13800770009');

    $this->actingAs($user, 'web')
        ->get('/user/goofish-assistant/authorize?code=ABCD1234')
        ->assertOk()
        ->assertSee('/user#/marketing/goofish-assistant?code=ABCD1234', false)
        ->assertSee('开通会员并授权');
});

it('purchases a separate 30 day goofish assistant membership for 15 yuan', function () {
    $user = makeGoofishAssistantUser();

    $this->actingAs($user, 'web')
        ->postJson('/user/goofish-assistant/subscription')
        ->assertOk()
        ->assertJsonPath('data.price', 15)
        ->assertJsonPath('data.active', true);

    $limit = AiGatewayUserLimit::ensureForUser((int) $user->id)->fresh();
    expect((float) $user->fresh()->wallet->balance)->toBe(35.0)
        ->and($limit->goofish_assistant_expires_at)->not->toBeNull()
        ->and($limit->xhs_assistant_expires_at)->toBeNull();
});

it('keeps only the most recently authorized goofish session online', function () {
    $user = makeGoofishAssistantUser('13800770002');
    AiGatewayUserLimit::ensureForUser((int) $user->id)
        ->forceFill(['goofish_assistant_expires_at' => now()->addDays(30)])
        ->save();

    $tokens = [];
    foreach (['device-a', 'device-b'] as $deviceId) {
        $session = $this->postJson('/v1/goofish-assistant/device-sessions', [
            'device_id' => $deviceId,
            'device_name' => strtoupper($deviceId),
        ])->assertCreated()->json('data');

        $this->actingAs($user, 'web')
            ->postJson('/user/goofish-assistant/device-authorizations', ['code' => $session['user_code']])
            ->assertOk();

        $tokens[] = $this->postJson('/v1/goofish-assistant/device-sessions/'.$session['session_id'].'/exchange', [
            'device_id' => $deviceId,
        ])->assertOk()->assertJsonStructure(['data' => ['device_token']])->json('data.device_token');
    }

    expect(GoofishAssistantDevice::query()->where('user_id', $user->id)->active()->count())->toBe(1);
    $this->withToken($tokens[0])->getJson('/v1/goofish-assistant/profile')->assertUnauthorized();
    $this->withToken($tokens[1])->getJson('/v1/goofish-assistant/profile')->assertOk();
});

it('returns profile for an active device and rejects expired membership', function () {
    $user = makeGoofishAssistantUser('13800770003', 8.6);
    $limit = AiGatewayUserLimit::ensureForUser((int) $user->id);
    $limit->forceFill(['goofish_assistant_expires_at' => now()->addDays(10)])->save();
    [$device, $token] = GoofishAssistantDevice::issue($user, 'machine-one', 'My PC');

    $this->withToken($token)
        ->getJson('/v1/goofish-assistant/profile')
        ->assertOk()
        ->assertJsonPath('data.user_id', $user->id)
        ->assertJsonPath('data.balance', 8.6)
        ->assertJsonPath('data.device.id', $device->id)
        ->assertJsonPath('data.subscription.active', true);

    $limit->forceFill(['goofish_assistant_expires_at' => now()->subMinute()])->save();
    $this->withToken($token)
        ->getJson('/v1/goofish-assistant/profile')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'subscription_required');
});

it('logs the current goofish session out', function () {
    $user = makeGoofishAssistantUser('13800770004');
    AiGatewayUserLimit::ensureForUser((int) $user->id)
        ->forceFill(['goofish_assistant_expires_at' => now()->addDays(30)])
        ->save();
    [$first, $token] = GoofishAssistantDevice::issue($user, 'one', 'One');

    $this->withToken($token)
        ->postJson('/v1/goofish-assistant/logout')
        ->assertOk();

    expect($first->fresh()->isActive())->toBeFalse();
    $this->withToken($token)->getJson('/v1/goofish-assistant/profile')->assertUnauthorized();
});
