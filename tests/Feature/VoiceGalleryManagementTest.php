<?php

use App\Models\AdminUser;
use App\Models\User;

function makeVoiceGalleryAdmin(): AdminUser
{
    return AdminUser::query()->create([
        'name' => 'Voice Admin',
        'phone' => '13900888000',
        'password' => 'password',
        'status' => 1,
    ]);
}

function makeVoiceGalleryUser(): User
{
    return User::query()->create([
        'phone' => '13800888000',
        'nick_name' => 'Voice User',
    ]);
}

it('lets admins manage voice gallery items and exposes active voices to users', function () {
    $admin = makeVoiceGalleryAdmin();
    $user = makeVoiceGalleryUser();

    $create = $this->actingAs($admin, 'admin')
        ->postJson('/api/admin/voice-gallery', [
            'name' => '央视纪录片男声',
            'voice_id' => 'test-documentary-voice-001',
            'provider' => 'fish_audio',
            'category' => '宣传片',
            'description' => '厚重、稳定，适合宣传片旁白。',
            'tags' => ['宣传片', '男声'],
            'sort_order' => 1,
            'enabled' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('data.item.voice_id', 'test-documentary-voice-001');

    $id = $create->json('data.item.id');

    $this->actingAs($admin, 'admin')
        ->patchJson("/api/admin/voice-gallery/{$id}", [
            'name' => '宣传片浑厚男声',
            'enabled' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.item.name', '宣传片浑厚男声');

    $this->actingAs($user, 'web')
        ->getJson('/user/voice-gallery')
        ->assertOk()
        ->assertJsonPath('data.voices.0.name', '宣传片浑厚男声')
        ->assertJsonPath('data.voices.0.favorite', false);
});

it('lets users favorite and unfavorite voice gallery items', function () {
    $admin = makeVoiceGalleryAdmin();
    $user = makeVoiceGalleryUser();

    $id = $this->actingAs($admin, 'admin')
        ->postJson('/api/admin/voice-gallery', [
            'name' => '童声绘本',
            'voice_id' => 'storybook-test-voice-001',
            'provider' => 'fish_audio',
            'category' => '绘本',
            'sort_order' => 1,
            'enabled' => true,
        ])
        ->json('data.item.id');

    $this->actingAs($user, 'web')
        ->postJson("/user/voice-gallery/{$id}/favorite")
        ->assertOk()
        ->assertJsonPath('data.favorite', true);

    $this->actingAs($user, 'web')
        ->getJson('/user/voice-gallery')
        ->assertOk()
        ->assertJsonPath('data.voices.0.favorite', true);

    $this->actingAs($user, 'web')
        ->deleteJson("/user/voice-gallery/{$id}/favorite")
        ->assertOk()
        ->assertJsonPath('data.favorite', false);
});
