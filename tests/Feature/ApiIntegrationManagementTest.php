<?php

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function makeApiIntegrationAdmin(): AdminUser
{
    return AdminUser::query()->create([
        'name' => 'API Admin',
        'phone' => '13900239000',
        'password' => 'password',
        'status' => 1,
    ]);
}

function makeApiIntegrationUser(): User
{
    return User::query()->create([
        'phone' => '13800238000',
        'nick_name' => 'Gateway User',
    ]);
}

it('seeds default api integrations for chat image video and audio', function () {
    config([
        'ai_gateway.yunwu_base_url' => 'https://api.openlux.ai/v1',
        'ai_gateway.yunwu_api_key' => 'sk-openlux-test',
        'ai_gateway.default_chat_model' => 'gpt-5.6-sol',
        'ai_gateway.default_image_model' => 'gpt-image-2',
        'ai_gateway.default_video_model' => 'happyhorse-1.1-r2v',
        'voice_clone.base_url' => 'https://api.fish.audio',
        'voice_clone.api_key' => 'fish-test-key',
        'voice_clone.tts_model' => 's2-pro',
    ]);

    $admin = makeApiIntegrationAdmin();

    $this->actingAs($admin, 'admin')
        ->getJson('/api/admin/api-integrations')
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonCount(4, 'data.groups')
        ->assertJsonPath('data.groups.chat.0.provider', 'openlux')
        ->assertJsonPath('data.groups.chat.0.model', 'gpt-5.6-sol')
        ->assertJsonPath('data.groups.chat.0.is_default', true)
        ->assertJsonPath('data.groups.chat.0.api_key', null)
        ->assertJsonPath('data.groups.chat.0.api_key_masked', 'sk-o...test')
        ->assertJsonPath('data.groups.image.0.model', 'gpt-image-2')
        ->assertJsonPath('data.groups.video.0.model', 'minimax-h3-comfy')
        ->assertJsonPath('data.groups.audio.0.provider', 'fish_audio')
        ->assertJsonPath('data.groups.audio.0.model', 's2-pro');
});

it('keeps one default supplier per overlapping model', function () {
    $admin = makeApiIntegrationAdmin();
    $first = $this->actingAs($admin, 'admin')->postJson('/api/admin/api-integrations', [
        'category' => 'chat', 'name' => 'Provider A', 'provider' => 'provider_a',
        'base_url' => 'https://a.example/v1', 'api_key' => 'a-key', 'model' => 'gpt-5.5',
        'models' => [['model' => 'gpt-5.5', 'upstream_model' => 'gpt-5.5']],
    ])->assertCreated()->json('data.integration.models.0.id');
    $second = $this->actingAs($admin, 'admin')->postJson('/api/admin/api-integrations', [
        'category' => 'chat', 'name' => 'Provider B', 'provider' => 'provider_b',
        'base_url' => 'https://b.example/v1', 'api_key' => 'b-key', 'model' => 'gpt-5.5',
        'models' => [['model' => 'gpt-5.5', 'upstream_model' => 'gpt-5.5']],
    ])->assertCreated()->json('data.integration.models.0.id');

    $this->actingAs($admin, 'admin')->patchJson("/api/admin/api-integration-models/{$second}/default")->assertOk();

    expect(\App\Models\AiApiIntegrationModel::query()->where('model', 'gpt-5.5')->where('is_default', true)->count())->toBe(1)
        ->and(\App\Models\AiApiIntegrationModel::query()->find($first)->is_default)->toBeFalse()
        ->and(\App\Models\AiApiIntegrationModel::query()->find($second)->is_default)->toBeTrue();
});

it('lets admins disable a default model and removes it from the user catalog', function () {
    $admin = makeApiIntegrationAdmin();
    $user = makeApiIntegrationUser();
    $modelId = $this->actingAs($admin, 'admin')->postJson('/api/admin/api-integrations', [
        'category' => 'chat', 'name' => 'Provider Toggle', 'provider' => 'provider_toggle',
        'base_url' => 'https://toggle.example/v1', 'api_key' => 'toggle-key', 'model' => 'toggle-chat',
        'models' => [['model' => 'toggle-chat', 'upstream_model' => 'toggle-chat']],
    ])->assertCreated()->json('data.integration.models.0.id');

    $this->actingAs($admin, 'admin')->patchJson("/api/admin/api-integration-models/{$modelId}/default")->assertOk();
    $this->actingAs($admin, 'admin')->patchJson("/api/admin/api-integration-models/{$modelId}", [
        'enabled' => false,
    ])->assertOk();

    $model = \App\Models\AiApiIntegrationModel::query()->findOrFail($modelId);
    expect($model->enabled)->toBeFalse()->and($model->is_default)->toBeFalse();

    $catalog = $this->actingAs($user)->getJson('/user/api-keys')->assertOk()->json('data.models');
    expect(collect($catalog)->pluck('models')->flatten(1)->pluck('model'))->not->toContain('toggle-chat');
});

it('discovers a suppliers model list from its models endpoint', function () {
    Http::fake(['catalog.example/v1/models' => Http::response([
        'data' => [['id' => 'gpt-5.5'], ['id' => 'gpt-image-2'], ['id' => 'gpt-5.5']],
    ])]);
    $admin = makeApiIntegrationAdmin();

    $this->actingAs($admin, 'admin')->postJson('/api/admin/api-integrations/discover-models', [
        'base_url' => 'https://catalog.example/v1', 'api_key' => 'secret',
    ])->assertOk()->assertJsonPath('data.count', 2)
        ->assertJsonPath('data.models.0', 'gpt-5.5')
        ->assertJsonPath('data.models.1', 'gpt-image-2');
});

it('lets admins create a new integration and move the default without exposing secrets', function () {
    $admin = makeApiIntegrationAdmin();

    $createResponse = $this->actingAs($admin, 'admin')
        ->postJson('/api/admin/api-integrations', [
            'category' => 'chat',
            'name' => 'GPT 5.5 Backup',
            'provider' => 'openai_proxy',
            'base_url' => 'https://proxy.example.com/v1',
            'api_key' => 'sk-new-secret-123456',
            'model' => 'gpt-5.5',
            'enabled' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('data.integration.api_key', null)
        ->assertJsonPath('data.integration.api_key_masked', 'sk-n...3456');

    $id = $createResponse->json('data.integration.id');

    $this->actingAs($admin, 'admin')
        ->patchJson("/api/admin/api-integrations/{$id}/default")
        ->assertOk()
        ->assertJsonPath('data.integration.is_default', true);

    $groups = $this->actingAs($admin, 'admin')
        ->getJson('/api/admin/api-integrations')
        ->assertOk()
        ->json('data.groups');

    expect(collect($groups)->flatten(1)->pluck('id'))->not->toContain($id)
        ->and(\App\Models\AiApiIntegration::query()->findOrFail($id)->is_default)->toBeTrue();
});

it('prevents deleting the current default integration', function () {
    $admin = makeApiIntegrationAdmin();

    $list = $this->actingAs($admin, 'admin')
        ->getJson('/api/admin/api-integrations')
        ->assertOk();

    $defaultId = $list->json('data.groups.chat.0.id');

    $this->actingAs($admin, 'admin')
        ->deleteJson("/api/admin/api-integrations/{$defaultId}")
        ->assertStatus(422)
        ->assertJsonPath('status', 'fail');
});

it('does not expose billing multiplier in the user visible model catalog', function () {
    $user = makeApiIntegrationUser();

    $this->actingAs($user, 'web')
        ->getJson('/user/api-keys')
        ->assertOk()
        ->assertJsonMissingPath('data.models.0.billing_multiplier')
        ->assertJsonMissingPath('data.models.0.provider')
        ->assertJsonMissingPath('data.models.0.base_url')
        ->assertJsonMissingPath('data.models.0.api_key');
});
