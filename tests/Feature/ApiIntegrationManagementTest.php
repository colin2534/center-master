<?php

use App\Models\AdminUser;
use App\Models\AiApiIntegration;
use Illuminate\Support\Facades\Http;

function makeApiIntegrationAdmin(): AdminUser
{
    return AdminUser::create(['name' => 'API Admin', 'phone' => '13900239000', 'password' => 'password', 'status' => 1]);
}

it('lists seven categories without seeding providers or making network requests', function () {
    Http::preventStrayRequests(); Http::fake();
    $this->actingAs(makeApiIntegrationAdmin(), 'admin')->getJson('/api/admin/api-integrations')
        ->assertOk()->assertJsonCount(7, 'data.groups')->assertJsonCount(0, 'data.groups.chat');
    expect(AiApiIntegration::count())->toBe(0);
    Http::assertNothingSent();
});

it('creates providers visibly and switches defaults across different model IDs', function () {
    $this->actingAs(makeApiIntegrationAdmin(), 'admin');
    $payload = ['category' => 'chat', 'name' => 'Provider A', 'provider' => 'openai_compatible',
        'base_url' => 'https://a.example/v1', 'api_key' => 'secret-test-key', 'model' => 'Exact-A', 'enabled' => true, 'is_default' => true];
    $first = $this->postJson('/api/admin/api-integrations', $payload)->assertCreated()->json('data.integration.id');
    $second = $this->postJson('/api/admin/api-integrations', array_merge($payload, ['name' => 'Provider B', 'model' => 'Exact-B']))
        ->assertCreated()->assertJsonPath('data.integration.api_key', null)->json('data.integration.id');
    expect(AiApiIntegration::find($first)->is_default)->toBeFalse();
    expect(AiApiIntegration::defaultFor('chat')->id)->toBe($second);
    $this->getJson('/api/admin/api-integrations')->assertJsonCount(2, 'data.groups.chat')->assertDontSee('secret-test-key');
});

it('protects the default from deletion and disabling but can remove a nondefault permanently', function () {
    $this->actingAs(makeApiIntegrationAdmin(), 'admin');
    $item = AiApiIntegration::create(['category' => 'chat', 'name' => 'Current', 'provider' => 'apifan',
        'base_url' => 'https://example.com/v1', 'api_key' => 'secret', 'model' => 'model-id', 'enabled' => true, 'is_default' => true]);
    $this->deleteJson('/api/admin/api-integrations/'.$item->id)->assertUnprocessable();
    $this->patchJson('/api/admin/api-integrations/'.$item->id, ['enabled' => false])->assertUnprocessable();
    $other = $item->replicate(); $other->is_default = false; $other->save();
    $this->deleteJson('/api/admin/api-integrations/'.$other->id)->assertOk();
    $this->getJson('/api/admin/api-integrations')->assertJsonCount(1, 'data.groups.chat');
});

it('retires per-model discovery and default routes', function () {
    $this->actingAs(makeApiIntegrationAdmin(), 'admin')->postJson('/api/admin/api-integrations/discover-models', [])->assertNotFound();
    $this->patchJson('/api/admin/api-integration-models/1/default')->assertNotFound();
});
