<?php

use App\Models\AiApiIntegration;
use App\Models\User;
use App\Models\UserWallet;
use Illuminate\Support\Facades\Http;

it('sends the displayed template with the new case and preserves the three motif results', function () {
    $user=User::create(['email'=>'asset-template@example.invalid','password'=>'test']);
    UserWallet::create(['id'=>$user->id,'balance'=>100]);
    AiApiIntegration::create(['category'=>'chat','name'=>'test','provider'=>'apifan','base_url'=>'https://asset-test.invalid/v1',
        'api_key'=>'test-key','model'=>'test-model','enabled'=>true,'is_default'=>true]);
    Http::preventStrayRequests();
    Http::fake(['asset-test.invalid/*'=>Http::response(['choices'=>[['message'=>['content'=>json_encode(['panorama'=>'个人基础信息\n所属行业：[新案例]','motifs1'=>'痛点','motifs2'=>'身份','motifs3'=>'成长'],JSON_UNESCAPED_UNICODE)]]]],200)]);
    $response=$this->actingAs($user,'web')->postJson('/user/ai/workflow/run', ['type'=>'clean_personal_info','input_data'=>['prompt'=>'新案例：鲜花零售']]);
    $response->assertOk()->assertJsonPath('code',200)->assertJsonPath('data.output_data.panorama', '个人基础信息\n所属行业：[新案例]')->assertJsonPath('data.output_data.motifs3','成长');
    $template=json_decode(file_get_contents(resource_path('data/product-asset-template.json')),true);
    Http::assertSent(fn ($request)=>str_contains($request['messages'][1]['content'],$template['template'])
        && str_contains($request['messages'][1]['content'],$template['instruction'])
        && str_contains($request['messages'][1]['content'],'新案例：鲜花零售'));
});
