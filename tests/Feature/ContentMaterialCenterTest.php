<?php

use App\Models\ContentMaterial;
use App\Models\User;

function makeContentMaterialUser(string $phone): User
{
    return User::query()->create([
        'phone' => $phone,
        'nick_name' => 'Material User',
    ]);
}

it('lets a user collect review and list content materials', function () {
    $user = makeContentMaterialUser('13800990101');

    $created = $this->actingAs($user, 'web')
        ->postJson('/user/content-materials', [
            'source_platform' => 'xiaohongshu',
            'content_type' => 'video',
            'title' => 'Little Fox learns focus',
            'source_url' => 'https://www.xiaohongshu.com/explore/example',
            'author_name' => 'Story Account',
            'transcript' => 'Little Fox sat still and watched the water.',
            'tags' => ['storybook', 'focus'],
            'metrics' => ['likes' => 120, 'collects' => 36],
        ])
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('data.status', 'inbox')
        ->assertJsonPath('data.has_transcript', true);

    $id = $created->json('data.id');

    $this->actingAs($user, 'web')
        ->postJson("/user/content-materials/{$id}/review", ['status' => 'library'])
        ->assertOk()
        ->assertJsonPath('data.status', 'library');

    $this->actingAs($user, 'web')
        ->getJson('/user/content-materials?status=library&q=focus')
        ->assertOk()
        ->assertJsonPath('data.summary.library', 1)
        ->assertJsonPath('data.items.0.id', $id)
        ->assertJsonPath('data.items.0.title', 'Little Fox learns focus');

    expect(ContentMaterial::query()->findOrFail($id)->metricSnapshots()->count())->toBe(1);
});

it('does not expose one users material to another user', function () {
    $owner = makeContentMaterialUser('13800990102');
    $other = makeContentMaterialUser('13800990103');
    $material = ContentMaterial::query()->create([
        'user_id' => $owner->id,
        'source_platform' => 'manual',
        'content_type' => 'text',
        'title' => 'Private material',
        'status' => 'library',
    ]);

    $this->actingAs($other, 'web')
        ->getJson("/user/content-materials/{$material->id}")
        ->assertNotFound();
});
