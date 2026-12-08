<?php

use App\Models\AiApiIntegration;
use App\Models\User;
use App\Models\UserWallet;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use App\Services\Workflow\ProductAssetCleanerPrompt;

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

it('applies the same product-line rules to an unrelated business', function () {
    $messages=ProductAssetCleanerPrompt::messages('鲜花零售面向个人买家；企业花艺布置面向公司采购，可分别购买。');
    expect($messages[0]['content'])->toContain('并列的主要产品线')
        ->and($messages[0]['content'])->toContain('不套用示例行业')
        ->and($messages[0]['content'])->not->toContain('如资料涉及高中升学')
        ->and($messages[1]['content'])->toContain('鲜花零售面向个人买家');
});

it('loads the private company knowledge only for the internal deployment', function () {
    Storage::fake('local');
    Storage::disk('local')->put('knowledge/nuodun-product-2.1.md', '高中升本科；本科升硕；在读教学托管');
    $user=User::create(['email'=>'knowledge@example.invalid','password'=>'test']);
    config(['app.internal_brand'=>true]);
    $this->actingAs($user,'web')->getJson('/user/personal-info/product-knowledge')
        ->assertOk()->assertJsonPath('data.content','高中升本科；本科升硕；在读教学托管');
    config(['app.internal_brand'=>false]);
    $this->getJson('/user/personal-info/product-knowledge')->assertNotFound();
});
