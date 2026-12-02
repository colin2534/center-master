<?php

use App\Models\AiGatewayModelPolicy;
use App\Models\AiGatewayUserLimit;
use App\Models\PlatformApiKey;
use App\Models\User;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use App\Services\AiGateway\AiGatewayService;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;

function makeBillingUser(float $balance = 10): User
{
    $user = User::query()->create([
        'phone' => '1380099'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
        'nick_name' => 'Billing User',
    ]);

    UserWallet::query()->create([
        'id' => $user->id,
        'balance' => $balance,
    ]);

    return $user;
}

it('bills image generation as a fixed 0.30 yuan balance charge', function () {
    $user = makeBillingUser(10);
    $apiKey = PlatformApiKey::query()->create([
        'user_id' => $user->id,
        'name' => 'Default Key',
        'key_prefix' => 'test',
        'key_hash' => PlatformApiKey::hashPlainKey('billing-test-key'),
        'status' => 'active',
    ]);
    $limit = AiGatewayUserLimit::ensureForUser((int) $user->id);
    $policy = AiGatewayModelPolicy::query()->updateOrCreate(
        ['model' => 'gpt-image-2'],
        [
            'provider' => 'yunwu',
            'upstream_model' => 'gpt-image-2',
            'type' => 'image',
            'enabled' => true,
            'image_price' => 0.30,
            'billing_multiplier' => 2,
        ]
    );

    $log = app(AiGatewayService::class)->recordResult(
        Request::create('/v1/images/generations', 'POST', ['model' => 'gpt-image-2', 'prompt' => 'test prompt']),
        $apiKey,
        $limit,
        $policy,
        'image_generation',
        '/v1/images/generations',
        microtime(true),
        new ClientResponse(new PsrResponse(200, ['Content-Type' => 'application/json'], json_encode(['data' => [['url' => 'https://example.com/image.png']]]))),
    );

    expect((float) $log->billed_amount)->toBe(0.3);
    expect((float) $user->fresh()->wallet->balance)->toBe(9.7);
});

it('charges 5 yuan after a voice clone is created successfully', function () {
    config([
        'voice_clone.api_key' => 'fish-test-key',
        'voice_clone.base_url' => 'https://api.fish.audio',
    ]);
    configureAiCategoryForTest('audio');

    Storage::fake('local');
    $user = makeBillingUser(10);

    Http::fake([
        'api.fish.audio/model' => Http::response([
            '_id' => 'voice-created-001',
            'title' => 'Test Voice',
            'state' => 'trained',
        ], 200),
    ]);

    $this->actingAs($user, 'web')
        ->post('/user/voice-clone/voices', [
            'title' => 'Test Voice',
            'description' => 'Sample',
            'audio' => UploadedFile::fake()->create('sample.mp3', 100, 'audio/mpeg'),
        ])
        ->assertOk()
        ->assertJsonPath('code', 200)
        ->assertJsonPath('data.billing.billed_amount', 5);

    expect((float) $user->fresh()->wallet->balance)->toBe(5.0);
    expect((float) UserTransaction::query()->where('user_id', $user->id)->latest('id')->value('price'))->toBe(5.0);
});

it('charges fish audio tts by utf8 bytes at a 5x markup', function () {
    config([
        'voice_clone.api_key' => 'fish-test-key',
        'voice_clone.base_url' => 'https://api.fish.audio',
        'voice_clone.tts_usd_per_million_bytes' => 15,
        'voice_clone.usd_cny_rate' => 7.2,
        'voice_clone.tts_billing_multiplier' => 5,
    ]);
    configureAiCategoryForTest('audio');

    Storage::fake('audio');
    $user = makeBillingUser(10);
    $text = str_repeat('a', 1000);

    Http::fake([
        'api.fish.audio/v1/tts' => Http::response('audio-bytes', 200, ['Content-Type' => 'audio/mpeg']),
    ]);

    $this->actingAs($user, 'web')
        ->postJson('/user/voice-clone/tts', [
            'voice_id' => 'voice-001',
            'text' => $text,
            'format' => 'mp3',
        ])
        ->assertOk()
        ->assertJsonPath('code', 200)
        ->assertJsonPath('data.billing.text_bytes', 1000)
        ->assertJsonPath('data.billing.billed_amount', 0.54);

    expect((float) $user->fresh()->wallet->balance)->toBe(9.46);
});
