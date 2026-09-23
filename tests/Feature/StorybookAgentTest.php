<?php
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;

it('maps H3 megapixels like the local ResolutionSelector independently of old quality tiers',function(){
    $c=app(\App\Http\Controllers\User\StorybookVideoController::class);
    $m=new ReflectionMethod($c,'h3ComfyDimensions');
    expect($m->invoke($c,'16:9','720p',1.0))->toBe([1376,768]);
    expect($m->invoke($c,'16:9','1080p',0.3))->toBe([736,416]);
    expect($m->invoke($c,'16:9','720p',0.7))->toBe([1152,640]);
    expect($m->invoke($c,'9:16','720p',1.0))->toBe([768,1376]);
});

it('rejects explicit R2V requests without images before submitting any task',function(){
    Http::preventStrayRequests();
    $u=User::create(['phone'=>'137'.random_int(10000000,99999999),'nick_name'=>'R2V Test']);
    $this->actingAs($u)->postJson('/user/animated-storybook-video/shot-video',['model'=>'minimax-h3-comfy','h3_mode'=>'reference','prompt'=>'A character moves slowly.','reference_images'=>[]])->assertStatus(422)->assertJsonValidationErrors('reference_images');
    Http::assertNothingSent();
});

it('requests JSON explicitly when the provider requires json_object mode', function () {
    Http::preventStrayRequests();
    Http::fake(['https://agent-test.invalid/*' => function ($request) {
        $messages = implode(' ', array_column($request['messages'], 'content'));
        return stripos($messages, 'json') === false
            ? Http::response(['error'=>['message'=>'messages must contain json']],400)
            : Http::response(['choices'=>[['message'=>['content'=>'{"ok":true}']]],'usage'=>[]],200);
    }]);
    $controller = app(\App\Http\Controllers\User\StorybookVideoController::class);
    $method = new ReflectionMethod($controller, 'requestAnimatedStoryPlanJson');
    $result = $method->invoke($controller, ['api_key'=>'test','base_url'=>'https://agent-test.invalid','path'=>'/chat/completions','model'=>'test'], [['role'=>'user','content'=>'只返回 {"ok":true}。']], 16, false);
    expect($result['decoded'])->toBe(['ok'=>true]);
    Http::assertSentCount(1);
});

it('isolates agent drafts and rejects stale revisions', function () {
    Storage::fake('local');
    $owner=User::create(['phone'=>'135'.random_int(10000000,99999999),'nick_name'=>'Agent Test']);
    $other=User::create(['phone'=>'136'.random_int(10000000,99999999),'nick_name'=>'Other Test']);
    $this->actingAs($owner)->getJson('/user/storybook-agent/draft')->assertOk()->assertJsonPath('data.revision',0);
    $payload=['revision'=>0,'draft'=>['script'=>'A rabbit sees a flower.']];
    $this->putJson('/user/storybook-agent/draft',$payload)->assertOk()->assertJsonPath('data.revision',1);
    Storage::disk('local')->assertExists('storybook-agent/'.$owner->id.'.json');
    $this->putJson('/user/storybook-agent/draft',$payload)->assertStatus(409);
    $this->actingAs($other)->getJson('/user/storybook-agent/draft')->assertJsonPath('data.draft',null);
    $this->actingAs($owner)->getJson('/user/storybook-agent/draft')->assertJsonPath('data.draft.script','A rabbit sees a flower.');
});

it('blocks planning before confirmation without contacting providers',function(){
    Http::preventStrayRequests();
    $u=User::create(['phone'=>'137'.random_int(10000000,99999999),'nick_name'=>'Agent Test']);
    $this->actingAs($u)->postJson('/user/storybook-agent/plan',['stage'=>'shots','script'=>'A rabbit sees a flower.','assets'=>[],'shots'=>[],'confirmed'=>['assets'=>false]])->assertStatus(422);
    Http::assertNothingSent();
});
