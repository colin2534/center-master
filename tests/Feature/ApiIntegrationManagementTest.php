<?php

use App\Models\AdminUser;
use App\Models\User;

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
        'ai_gateway.yunwu_base_url' => 'https://yunwu.ai/v1',
        'ai_gateway.yunwu_api_key' => 'sk-yunwu-test',
        'ai_gateway.default_chat_model' => 'gpt-5.5',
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
        ->assertJsonPath('data.groups.chat.0.provider', 'yunwu')
        ->assertJsonPath('data.groups.chat.0.model', 'gpt-5.5')
        ->assertJsonPath('data.groups.chat.0.is_default', true)
        ->assertJsonPath('data.groups.chat.0.api_key', null)
        ->assertJsonPath('data.groups.chat.0.api_key_masked', 'sk-y...test')
        ->assertJsonPath('data.groups.image.0.model', 'gpt-image-2')
        ->assertJsonPath('data.groups.video.0.model', 'happyhorse-1.1-r2v')
        ->assertJsonPath('data.groups.audio.0.provider', 'fish_audio')
        ->assertJsonPath('data.groups.audio.0.model', 's2-pro');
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

    $this->actingAs($admin, 'admin')
        ->getJson('/api/admin/api-integrations')
        ->assertOk()
        ->assertJsonPath('data.groups.chat.0.id', $id)
        ->assertJsonPath('data.groups.chat.0.is_default', true)
        ->assertJsonPath('data.groups.chat.0.api_key', null);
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
        ->assertJsonMissingPath('data.models.0.billing_multiplier');
});
