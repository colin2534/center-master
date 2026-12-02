<?php

use App\Models\AiGatewayModelPolicy;
use App\Models\PlatformApiKey;
use App\Models\User;
use App\Models\UserWallet;
use App\Services\AiGateway\AiGatewayService;
use Illuminate\Http\Request;

it('enforces the key whitelist against the actual category default', function () {
    \App\Models\AiApiIntegration::create(['category' => 'chat', 'name' => 'Default', 'provider' => 'apifan',
        'base_url' => 'https://example.test/v1', 'api_key' => 'test-key', 'model' => 'gpt-5.5', 'enabled' => true, 'is_default' => true]);
    $user = User::query()->create([
        'phone' => '13800338000',
        'nick_name' => 'Gateway Whitelist User',
    ]);
    UserWallet::query()->create([
        'id' => $user->id,
        'balance' => 100,
    ]);

    $plainKey = 'test-key';
    $apiKey = PlatformApiKey::query()->create([
        'user_id' => $user->id,
        'name' => 'Default Key',
        'key_prefix' => 'test',
        'key_hash' => PlatformApiKey::hashPlainKey($plainKey),
        'status' => 'active',
        'allowed_models' => ['some-other-model'],
    ]);

    AiGatewayModelPolicy::query()->updateOrCreate(
        ['model' => 'gpt-5.5'],
        [
            'provider' => 'yunwu',
            'upstream_model' => 'gpt-5.5',
            'type' => 'chat',
            'enabled' => true,
            'request_price' => 0.01,
            'billing_multiplier' => 2,
        ]
    );

    app(AiGatewayService::class)->prepareAccess(
        $apiKey,
        'chat',
        'unknown-expensive-model',
        Request::create('/v1/chat/completions', 'POST')
    );
})->throws(RuntimeException::class, 'Model is not allowed for this API key.');
