<?php

use App\Models\TalkingHeadProject;
use App\Models\User;

function makeTalkingHeadUser(string $phone): User
{
    return User::query()->create([
        'phone' => $phone,
        'nick_name' => 'Talking Head User',
    ]);
}

it('persists a talking head project and clears confirmations when confirmed inputs change', function () {
    $user = makeTalkingHeadUser('13800990201');

    $created = $this->actingAs($user, 'web')
        ->postJson('/user/talking-head-projects', [
            'title' => 'First talking project',
            'source_text' => 'Original source',
        ])
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('data.payload.source_text', 'Original source');

    $id = (int) $created->json('data.id');
    $payload = $created->json('data.payload');
    $payload['final_script'] = 'Confirmed script';
    $payload['audio_url'] = '/uploads/talking-head/audio.mp3';

    $this->actingAs($user, 'web')
        ->putJson("/user/talking-head-projects/{$id}", [
            'title' => 'First talking project',
            'current_step' => 3,
            'payload' => $payload,
            'script_confirmed' => true,
            'audio_confirmed' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.current_step', 3);

    $project = TalkingHeadProject::query()->findOrFail($id);
    expect($project->script_confirmed_at)->not->toBeNull()
        ->and($project->audio_confirmed_at)->not->toBeNull();

    $payload['final_script'] = 'Edited after confirmation';
    $payload['audio_url'] = '/uploads/talking-head/replaced.mp3';

    $this->actingAs($user, 'web')
        ->putJson("/user/talking-head-projects/{$id}", ['payload' => $payload])
        ->assertOk()
        ->assertJsonPath('data.script_confirmed_at', null)
        ->assertJsonPath('data.audio_confirmed_at', null);
});

it('keeps talking head projects private to their owner', function () {
    $owner = makeTalkingHeadUser('13800990202');
    $other = makeTalkingHeadUser('13800990203');
    $project = TalkingHeadProject::query()->create([
        'user_id' => $owner->id,
        'title' => 'Private project',
        'payload' => ['source_text' => 'Private'],
    ]);

    $this->actingAs($other, 'web')
        ->getJson("/user/talking-head-projects/{$project->id}")
        ->assertNotFound();
});
