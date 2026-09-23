<?php

use App\Models\User;
use App\Services\VideoGeneration\CanvasDirectorPlanningService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function directorTestUser(): User { return User::create(['phone' => '136'.random_int(10000000, 99999999), 'nick_name' => 'Director Test']); }

it('requires a valid director stage', function () {
    $user = directorTestUser();
    $this->actingAs($user)->postJson('/user/creative-canvases/director-plan', ['stage' => 'wrong', 'plan' => []])->assertUnprocessable();
});

it('returns an isolated director plan contract without submitting media', function () {
    $user = directorTestUser();
    $plan = ['version' => 1, 'revision' => 0, 'script' => '小狐狸发现一盘蔬菜。', 'confirmed' => []];
    $this->mock(CanvasDirectorPlanningService::class)->shouldReceive('plan')->once()->andReturn([
        'revision' => 1, 'stage' => 'audio', 'plan' => $plan + ['stage' => 'audio'], 'warnings' => [], 'validation' => ['audio' => true],
    ]);
    $this->actingAs($user)->postJson('/user/creative-canvases/director-plan', ['stage' => 'audio', 'plan' => $plan])
        ->assertOk()->assertJsonPath('data.stage', 'audio')->assertJsonMissingPath('data.task_id')->assertJsonMissingPath('data.request_id');
});
