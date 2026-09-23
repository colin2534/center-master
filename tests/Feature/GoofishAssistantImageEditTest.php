<?php

use App\Models\AiApiIntegration;
use App\Models\AiGatewayModelPolicy;
use App\Models\AiGatewayUserLimit;
use App\Models\GoofishAssistantDevice;
use App\Models\User;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

function makeGoofishImageUser(float $balance): array
{
    $user = User::query()->create(['phone' => '139'.random_int(10000000, 99999999), 'nick_name' => 'Image User']);
    UserWallet::query()->create(['id' => $user->id, 'balance' => $balance]);
    AiGatewayUserLimit::ensureForUser((int) $user->id)
        ->forceFill(['goofish_assistant_expires_at' => now()->addDays(30)])
        ->save();
    [, $token] = GoofishAssistantDevice::issue($user, 'image-device-'.$user->id, 'Image PC');

    AiApiIntegration::query()->updateOrCreate(
        ['category' => AiApiIntegration::CATEGORY_IMAGE, 'is_default' => true],
        ['name' => 'Image Test', 'provider' => 'openlux', 'base_url' => 'https://image.test/v1',
            'api_key' => 'test', 'model' => 'gpt-image-2', 'endpoint_path' => '/images/edits', 'enabled' => true]
    );
    AiGatewayModelPolicy::query()->updateOrCreate(['model' => 'gpt-image-2'], [
        'provider' => 'openlux', 'upstream_model' => 'gpt-image-2', 'type' => 'image',
        'enabled' => true, 'image_price' => 0.3,
    ]);

    return [$user, $token];
}

it('charges exactly 0.3 after a successful goofish image recreation', function () {
    [$user, $token] = makeGoofishImageUser(1.0);
    Http::fake(['image.test/*' => Http::response(['data' => [['url' => 'https://image.test/result.png']]], 200)]);

    $this->withToken($token)->post('/v1/goofish-assistant/images/edit', [
        'prompt' => '保持商品真实，清理背景并改善光线',
        'model' => 'gpt-image-2',
        'image' => UploadedFile::fake()->image('source.jpg', 800, 800),
    ])->assertOk()->assertJsonPath('data.0.url', 'https://image.test/result.png');

    expect((float) $user->fresh()->wallet->balance)->toBe(0.7)
        ->and(UserTransaction::query()->where('user_id', $user->id)
            ->where('transaction_type', UserTransaction::TransactionType_GoofishAssistantImageEdit)->count())->toBe(1);

    Http::assertSent(fn ($request) => str_contains($request->body(), '不得改变实物的品牌')
        && str_contains($request->body(), '保持商品真实'));
});

it('does not charge when upstream image recreation fails', function () {
    [$user, $token] = makeGoofishImageUser(1.0);
    Http::fake(['image.test/*' => Http::response(['error' => ['message' => 'busy']], 503)]);

    $this->withToken($token)->post('/v1/goofish-assistant/images/edit', [
        'prompt' => '优化商品图',
        'image' => UploadedFile::fake()->image('source.jpg', 800, 800),
    ])->assertStatus(502);

    expect((float) $user->fresh()->wallet->balance)->toBe(1.0);
});

it('rejects insufficient balance before submitting image recreation', function () {
    [, $token] = makeGoofishImageUser(0.2);
    Http::fake();

    $this->withToken($token)->post('/v1/goofish-assistant/images/edit', [
        'prompt' => '优化商品图',
        'image' => UploadedFile::fake()->image('source.jpg', 800, 800),
    ])->assertStatus(402)->assertJsonPath('error.code', 'insufficient_balance');

    Http::assertNothingSent();
});
