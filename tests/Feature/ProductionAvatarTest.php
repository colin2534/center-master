<?php

use App\Jobs\RunProductionAvatar;
use App\Models\AiApiIntegration;
use App\Models\ProductionAvatarTask;
use App\Models\ProductionVoice;
use App\Models\User;
use App\Services\Production\RunningHubService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['cache.stores.redis.driver' => 'array']);
    $this->user=User::create(['email'=>'avatar@example.invalid','password'=>'test']);
    config(['production_media.allowed_user_ids' => [(string) $this->user->id]]);
    AiApiIntegration::create(['category'=>'audio','name'=>'百炼','provider'=>'aliyun','base_url'=>'https://example.cn-beijing.maas.aliyuncs.com','api_key'=>'test-secret','model'=>'cosyvoice-v3.5-flash','enabled'=>true,'is_default'=>true]);
    AiApiIntegration::create(['category'=>'avatar','name'=>'RunningHub','provider'=>'runninghub','base_url'=>'https://www.runninghub.cn','api_key'=>'test-secret','model'=>RunningHubService::WORKFLOW,'enabled'=>true,'is_default'=>true]);
    $this->voice=ProductionVoice::create(['user_id'=>$this->user->id,'name'=>'测试音色','voice_id'=>'voice-1','model'=>'cosyvoice-v3.5-flash','workspace_host'=>'example.cn-beijing.maas.aliyuncs.com','kind'=>'existing','active'=>true]);
});

it('queues an avatar only once and protects private results', function () {
    Queue::fake(); Storage::fake('local'); Http::preventStrayRequests();
    $data=['voice_id'=>$this->voice->id,'text'=>'你好','ratio'=>'portrait','request_key'=>'avatar-request-12345678'];
    $this->actingAs($this->user,'web')->post('/user/production/avatars',$data+['image'=>UploadedFile::fake()->image('person.jpg',200,300)])->assertOk()->assertJsonPath('status','success');
    $this->post('/user/production/avatars',$data+['image'=>UploadedFile::fake()->image('person.jpg',200,300)])->assertOk();
    expect(ProductionAvatarTask::count())->toBe(1);
    Queue::assertPushed(RunProductionAvatar::class,1);
    $other=User::create(['email'=>'other-avatar@example.invalid','password'=>'test']);
    $this->actingAs($other,'web')->get('/user/production/avatars/'.ProductionAvatarTask::first()->id.'/video')->assertNotFound();
});

it('uses the website workflow nodes and rejects audio over 60 seconds', function () {
    Http::preventStrayRequests(); Http::fake(['www.runninghub.cn/*'=>Http::response(['code'=>0,'data'=>['taskId'=>'test-id']],200)]);
    $service=app(RunningHubService::class); $p=$service->integration();
    $service->create($p,'image.jpg','audio.wav','portrait',10.1);
    Http::assertSent(fn($r)=>$r['workflowId']===RunningHubService::WORKFLOW && $r['nodeInfoList'][2]['fieldValue']==='480' && $r['nodeInfoList'][4]['fieldValue']==='278');
    expect(fn()=>$service->create($p,'image.jpg','audio.wav','portrait',61))->toThrow(RuntimeException::class);
});

it('submits an avatar once and preserves its remote task identifier', function () {
    Queue::fake(); Storage::fake('local'); Http::preventStrayRequests();
    $wav='RIFF'.pack('V',40).'WAVEfmt '.pack('VvvVVvv',16,1,1,24000,48000,2,16).'data'.pack('V',4)."\0\0\0\0";
    Storage::disk('local')->put('test/person.jpg','test image');
    $task=ProductionAvatarTask::create(['user_id'=>$this->user->id,'voice_id'=>$this->voice->id,'request_key'=>'avatar-request-abcdef','text'=>'你好','ratio'=>'portrait','image_path'=>'test/person.jpg','status'=>'queued','rate'=>1,'volume'=>50]);
    Http::fake(function ($request) use ($wav) {
        if (str_contains($request->url(),'SpeechSynthesizer')) return Http::response(['output'=>['audio'=>['url'=>'https://result.oss-cn-beijing.aliyuncs.com/a.wav']]],200);
        if (str_contains($request->url(),'oss-cn-beijing')) return Http::response($wav,200);
        if (str_contains($request->url(),'/upload')) return Http::response(['code'=>0,'data'=>['fileName'=>'uploaded-file']],200);
        if (str_contains($request->url(),'/outputs')) return Http::response(['code'=>804],200);
        return Http::response(['code'=>0,'data'=>['taskId'=>'remote-task-123']],200);
    });
    (new RunProductionAvatar($task->id))->handle(app(\App\Services\Production\BailianVoiceService::class),app(RunningHubService::class));
    expect($task->fresh()->status)->toBe('video')->and($task->fresh()->external_task_id)->toBe('remote-task-123');
    (new RunProductionAvatar($task->id))->handle(app(\App\Services\Production\BailianVoiceService::class),app(RunningHubService::class));
    Http::assertSentCount(6);
});


it('routes longcat tasks to the saved workflow and the correct inputs', function () {
    Http::preventStrayRequests();
    Http::fake(['www.runninghub.cn/*'=>Http::response(['code'=>0,'data'=>['taskId'=>'123']],200)]);
    $service=app(RunningHubService::class);
    $service->create($service->integration(),'portrait.jpg','speech.wav','portrait',8.0,'longcat');
    Http::assertSent(fn($r)=>$r['workflowId']===RunningHubService::LONGCAT_WORKFLOW
        && $r['nodeInfoList'][0]['nodeId']==='1' && $r['nodeInfoList'][0]['fieldValue']==='portrait.jpg'
        && $r['nodeInfoList'][1]['nodeId']==='2' && $r['nodeInfoList'][1]['fieldValue']==='speech.wav'
        && $r['nodeInfoList'][2]['nodeId']==='33');
});


it('restricts unbilled avatar generation to approved trial accounts', function () {
    Queue::fake();
    config(['production_media.allowed_user_ids'=>[]]);
    $this->actingAs($this->user,'web')->post('/user/production/avatars-longcat', [])->assertForbidden();
    Queue::assertNothingPushed();
});
