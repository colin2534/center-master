<?php

use App\Models\User;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// ------------------------------- 基础路由
Route::view('/', 'home')->name('home');
Route::get('/r/{code}', '\App\Http\Controllers\User\Account@referralRedirect')
    ->where('code', '[A-Z2-9]{8}');
// 本地测试专用接口
if (class_exists(\App\Http\Controllers\TestCode\Lihz::class)) {
    Route::get('testCode/lihz', 'App\Http\Controllers\TestCode\Lihz@index');
}
if (class_exists(\App\Http\Controllers\TestCode\Shixuan::class)) {
    Route::get('testCode/shixuan', 'App\Http\Controllers\TestCode\Shixuan@index');
}
// ------------------------------- 基础路由 end

// ------------------------------- 订单模块
Route::get('/order', function () {
    return view('order');
}); // 订单页面
// 订单模块路由组
Route::group([
    'namespace' => '\App\Http\Controllers\Order',
    'prefix' => '/order'
], function (Router $router) {
    $router->post('pay', 'PayController@index'); // 获取支付信息/发起支付
    $router->get('pay_check/{order}', 'PayController@check'); // 检查支付状态
    $router->post('notify/weixin/{mchId}', 'Notify\WechatNotifyController@index')->where('mchId', '[0-9]+'); // 微信支付回调
    $router->post('notify/alipay/{mchId}', 'Notify\AlipayNotifyController@index')->where('mchId', '[0-9]+'); // 支付宝回调
});
// ------------------------------- 订单模块 end

// ------------------------------- 用户中心模块
Route::get('/user', function () {
    return view('user');
}); // 用户中心页面
Route::get('/user/internal-assistants', [\App\Http\Controllers\User\InternalAssistantDownloadController::class, 'index']);
Route::get('/user/internal-assistants/{package}/download', [\App\Http\Controllers\User\InternalAssistantDownloadController::class, 'download']);
if (app()->environment('local')) {
    Route::get('/dev-login', function () {
        abort_unless(in_array(request()->ip(), ['127.0.0.1', '::1'], true), 404);
        $user = User::where('phone', '13800138000')->firstOrFail();

        Auth::guard('web')->login($user, true);
        request()->session()->regenerate();
        return redirect('/user');
    });
}
Route::post('/user/email-login', '\App\Http\Controllers\User\Account@emailLogin')->middleware('throttle:5,1');
Route::post('/user/login', '\App\Http\Controllers\User\Account@login'); // 登录接口（无需登录验证）
Route::post('/user/getCode', '\App\Http\Controllers\User\Account@getCode'); // 获取登录验证码
Route::post('/v1/chat/completions', '\App\Http\Controllers\Gateway\OpenAiGatewayController@chatCompletions');
Route::post('/v1/images/generations', '\App\Http\Controllers\Gateway\OpenAiGatewayController@imageGenerations');
Route::post('/user/getCode', '\App\Http\Controllers\User\Account@getCode');
Route::post('/v1/chat/completions', '\App\Http\Controllers\Gateway\OpenAiGatewayController@chatCompletions');
Route::get('/user/image-studio/models', '\App\Http\Controllers\User\ImageStudioController@models')->middleware('auth:web');
Route::post('/user/image-studio/generate', '\App\Http\Controllers\User\ImageStudioController@generate')->middleware('auth:web');
Route::get('/user/image-studio/history', '\App\Http\Controllers\User\ImageStudioController@history')->middleware('auth:web');
Route::middleware('auth:web')->prefix('/user/creative-canvases')->group(function () {
    $controller = \App\Http\Controllers\User\CreativeCanvasController::class;
    Route::get('/', [$controller, 'index']);
    Route::post('/', [$controller, 'store']);
    Route::get('/models', [$controller, 'models']);
    Route::post('/story-plan', [\App\Http\Controllers\User\StorybookVideoController::class, 'planCanvasSeedanceStory']);
    Route::post('/director-plan', [$controller, 'directorPlan']);
    Route::post('/upload', [$controller, 'upload']);
    Route::post('/fish-voice-sample', [$controller, 'fishVoiceSample']);
    Route::get('/{id}', [$controller, 'show'])->whereNumber('id');
    Route::put('/{id}', [$controller, 'update'])->whereNumber('id');
    Route::delete('/{id}', [$controller, 'destroy'])->whereNumber('id');
});
Route::middleware('auth:web')->prefix('/user/storybook-agent')->group(function () {
    Route::get('/draft', [\App\Http\Controllers\User\StorybookAgentController::class, 'draft']);
    Route::put('/draft', [\App\Http\Controllers\User\StorybookAgentController::class, 'draft']);
    Route::post('/plan', [\App\Http\Controllers\User\StorybookVideoController::class, 'planNarratedAgent']);
});
Route::get('/user/image-studio/results/{requestId}', '\App\Http\Controllers\User\ImageStudioController@result')->middleware('auth:web');
Route::post('/v1/images/edits', '\App\Http\Controllers\Gateway\OpenAiGatewayController@imageEdits');
Route::get('/plugin/me', '\App\Http\Controllers\Gateway\JobClawPluginController@account');
Route::get('/v1/xhs-assistant/profile', '\App\Http\Controllers\Gateway\XhsAssistantAccessController@profile');
Route::post('/v1/goofish-assistant/device-sessions', '\App\Http\Controllers\Gateway\GoofishAssistantAccessController@createSession');
Route::post('/v1/goofish-assistant/device-sessions/{session}/exchange', '\App\Http\Controllers\Gateway\GoofishAssistantAccessController@exchange');
Route::get('/v1/goofish-assistant/profile', '\App\Http\Controllers\Gateway\GoofishAssistantAccessController@profile');
Route::post('/v1/goofish-assistant/logout', '\App\Http\Controllers\Gateway\GoofishAssistantAccessController@logout');
Route::post('/v1/goofish-assistant/images/edit', '\App\Http\Controllers\Gateway\GoofishAssistantAccessController@imageEdit');
Route::post('/payment/shouqianba/notify', '\App\Http\Controllers\Payment\ShouqianbaNotifyController');
Route::view('/payment/shouqianba/return', 'payment.shouqianba-return');
// 该组内所有接口都要求登录才能访问
Route::group([
    'namespace' => '\App\Http\Controllers\User',
    'prefix' => '/user',
    'middleware' => [
        'auth:web',
    ],
], function (Router $router) {
    $router->post('/password', 'Account@changePassword')->middleware('throttle:10,1');
    $router->get('/info', 'Account@info');  // 用户信息
    $router->get('/production/voices', 'ProductionVoiceController@index');
    $router->post('/production/voices', 'ProductionVoiceController@store')->middleware('throttle:10,1');
    $router->patch('/production/voices/{id}', 'ProductionVoiceController@update')->where('id', '[0-9]+');
    $router->get('/production/voices/{id}/preview', 'ProductionVoiceController@preview')->where('id', '[0-9]+');
    $router->post('/production/speech', 'ProductionSpeechController@store')->middleware('throttle:10,1');
    $router->get('/production/tasks', 'ProductionSpeechController@index');
    $router->get('/production/tasks/{id}', 'ProductionSpeechController@show')->where('id', '[0-9]+');
    $router->get('/production/tasks/{id}/audio', 'ProductionSpeechController@audio')->where('id', '[0-9]+');
    $router->get('/production/avatars-longcat', 'ProductionAvatarController@index')->defaults('engine','longcat');
    $router->post('/production/avatars-longcat', 'ProductionAvatarController@store')->defaults('engine','longcat')->middleware('throttle:10,1');
    $router->get('/production/avatars', 'ProductionAvatarController@index');
    $router->post('/production/avatars', 'ProductionAvatarController@store')->middleware('throttle:10,1');
    $router->post('/production/avatars/{id}/refresh', 'ProductionAvatarController@refresh')->where('id', '[0-9]+')->middleware('throttle:10,1');
    $router->get('/production/avatars/{id}/video', 'ProductionAvatarController@video')->where('id', '[0-9]+');
    $router->get('/production/avatars/{id}/audio', 'ProductionAvatarController@audio')->where('id', '[0-9]+');
    $router->get('/referrals', 'Account@referrals');  // 推荐列表
    $router->get('/logout', 'Account@logout'); // 登出
    $router->get('/api-keys', 'ApiKeyController@index');
    $router->post('/api-keys', 'ApiKeyController@create');
    $router->patch('/api-keys/{id}/enable', 'ApiKeyController@enable')->where('id', '[0-9]+');
    $router->patch('/api-keys/{id}/disable', 'ApiKeyController@disable')->where('id', '[0-9]+');
    $router->patch('/api-keys/{id}/default', 'ApiKeyController@setDefault')->where('id', '[0-9]+');
    $router->post('/api-keys/{id}/reset', 'ApiKeyController@reset')->where('id', '[0-9]+');
    $router->delete('/api-keys/{id}', 'ApiKeyController@destroy')->where('id', '[0-9]+');
    $router->get('/api-usage', 'ApiKeyController@usage');
    $router->get('/xhs-assistant/subscription', 'XhsAssistantSubscriptionController@show');
    $router->post('/xhs-assistant/subscription', 'XhsAssistantSubscriptionController@purchase');
    $router->post('/xhs-assistant/authorization', 'XhsAssistantSubscriptionController@authorization');
    $router->get('/goofish-assistant/subscription', 'GoofishAssistantSubscriptionController@show');
    $router->post('/goofish-assistant/subscription', 'GoofishAssistantSubscriptionController@purchase');
    $router->post('/goofish-assistant/device-authorizations', 'GoofishAssistantSubscriptionController@authorizeDevice');
    $router->get('/goofish-assistant/authorize', 'GoofishAssistantSubscriptionController@authorizePage');
    $router->get('/goofish-assistant/devices', 'GoofishAssistantSubscriptionController@devices');
    $router->delete('/goofish-assistant/devices/{device}', 'GoofishAssistantSubscriptionController@revoke')->where('device', '[0-9]+');

    $router->get('/index', 'Index@index'); // 用户中心首页数据

    // 收货地址管理路由
    $router->get('/address/list', 'Address@index'); // 地址列表
    $router->get('/address/{address}', 'Address@show')->where('address', '[0-9]+'); // 地址详情
    $router->post('/address', 'Address@store'); // 新增地址
    $router->post('/address/{address}/action', 'Address@action')->where('address', '[0-9]+'); // 修改地址

    // 测评卡设置路由
    $router->get('/testcard/setting', 'TestCard\Setting@get'); // 获取设置
    $router->post('/testcard/setting/logo', 'TestCard\Setting@uploadLogo'); // 上传 logo
    $router->post('/testcard/setting/logo/delete', 'TestCard\Setting@deleteLogo'); // 删除 logo
    $router->post('/testcard/setting/info_form', 'TestCard\Setting@saveInfoForm'); // 保存问卷表单

    // 测评卡分组路由
    $router->get('/testcard/group', 'TestCard\Group@index'); // 分组列表
    $router->post('/testcard/group', 'TestCard\Group@store'); // 创建分组
    $router->post('/testcard/group/{group}/note', 'TestCard\Group@updateNote')->where('group', '[0-9]+'); // 修改备注
    $router->delete('/testcard/group/{group}', 'TestCard\Group@destroy')->where('group', '[0-9]+'); // 删除分组

    // 测评卡查询路由
    $router->get('/testcard/query', 'TestCard\Query@index'); // 查询测评卡列表
    $router->post('/testcard/query/addToGroup', 'TestCard\Query@addToGroup'); // 批量添加到分组
    $router->get('/testcard/query/{card}', 'TestCard\Query@detail')->where('card', '[0-9]+'); // 测评卡详情
    $router->post('/testcard/query/{card}/note', 'TestCard\Query@updateNote')->where('card', '[0-9]+'); // 修改备注
    $router->post('/testcard/query/{card}/resetPassword', 'TestCard\Query@resetPassword')->where('card', '[0-9]+'); // 重置密码
    $router->post('/testcard/query/{card}/toggleViewReport', 'TestCard\Query@toggleViewReport')->where('card', '[0-9]+'); // 修改查看报告权限
    $router->get('/testcard/query/{card}/getReportUrl', 'TestCard\Query@getReportUrl')->where('card', '[0-9]+');
    // 商店模块路由（用户中心子模块）
    $router->get('/shop/package/list', 'Shop\ShopController@packageList'); // 商品包列表
    $router->get('/shop/package/{id}', 'Shop\ShopController@packageDetail'); // 商品包详情
    $router->post('/shop/package/{id}/buy', 'Shop\ShopController@buy'); // 购买商品包（创建订单）
    $router->get('/shop/orders', 'Shop\ShopController@orders'); // 用户订单列表
    $router->get('/shop/order/{id}', 'Shop\ShopController@orderDetail'); // 订单详情

    // 订单管理路由
    $router->get('/order/list', 'Order@index'); // 订单列表
    $router->get('/order/{id}', 'Order@show')->where('id', '[0-9]+'); // 订单详情

    // AI工作流模块
    $router->get('/ai/workflow/config', 'WorkflowConfigController@index'); // 1. 获取工作流配置列表 (刚才 404 的那个)
    $router->post('/ai/workflow/run', 'AiWorkflowController@run'); // 2. 创建 AI工作流任务
    $router->post('/ai/workflow/stream', 'AiWorkflowController@stream'); // 2.1 流式创建 AI工作流任务
    $router->post('/ai/workflow/moments-image', 'AiWorkflowController@generateMomentsImage'); // 2.2 确认朋友圈文案后补图
    $router->post('/ai/workflow/check', 'AiWorkflowController@check'); // 3. 检查AI工作流任务状态
    $router->get('/ai/workflow/records', 'AiWorkflowController@records'); // 4. 获取运行记录列表 (把这一行也挪进来，保持整齐)
    $router->post('/attachment/upload', 'AttachmentController@upload');  // 5.附件上传
    $router->get('/ai/workflow/record/{id}', 'AiWorkflowController@show'); // 6.查看使用记录 // 查看单条明细
    $router->get('/local-materials', 'LocalMaterialController@index');
    $router->post('/local-materials/path', 'LocalMaterialController@updatePath');
    $router->get('/local-materials/{source}/{id}', 'LocalMaterialController@show')->where(['source' => '[a-zA-Z0-9_-]+', 'id' => '[a-zA-Z0-9_-]+']);
    $router->get('/local-materials/{source}/{id}/image/{index}', 'LocalMaterialController@image')->where(['source' => '[a-zA-Z0-9_-]+', 'id' => '[a-zA-Z0-9_-]+', 'index' => '[0-9]+']);

    // 素材中心：站内长期沉淀的对标、热点与手动收录素材。
    $router->get('/video-copy-extractor', 'VideoCopyExtractorController@index');
    $router->post('/video-copy-extractor', 'VideoCopyExtractorController@store');
    $router->get('/content-materials', 'ContentMaterialController@index');
    $router->post('/content-materials', 'ContentMaterialController@store');
    $router->post('/content-materials/{id}/preview-cache', 'ContentMaterialController@preparePreview')->where('id', '[0-9]+');
    $router->get('/content-materials/{id}/preview-status', 'ContentMaterialController@previewStatus')->where('id', '[0-9]+');
    $router->get('/content-materials/{id}/preview', 'ContentMaterialController@preview')->where('id', '[0-9]+');
    $router->get('/content-materials/{id}/download', 'ContentMaterialController@download')->where('id', '[0-9]+');
    $router->get('/content-materials/{id}/download/audio', 'ContentMaterialController@downloadAudio')->where('id', '[0-9]+');
    $router->get('/content-materials/{id}', 'ContentMaterialController@show')->where('id', '[0-9]+');
    $router->put('/content-materials/{id}', 'ContentMaterialController@update')->where('id', '[0-9]+');
    $router->post('/content-materials/{id}/review', 'ContentMaterialController@review')->where('id', '[0-9]+');
    $router->post('/content-materials/{id}/transcription', 'ContentMaterialTranscriptionController@submit')->where('id', '[0-9]+');
    $router->get('/content-materials/{id}/transcription', 'ContentMaterialTranscriptionController@status')->where('id', '[0-9]+');
    $router->delete('/content-materials/{id}', 'ContentMaterialController@destroy')->where('id', '[0-9]+');
    $router->get('/content-material-folders', 'ContentMaterialFolderController@index');
    $router->post('/content-material-folders', 'ContentMaterialFolderController@store');
    $router->put('/content-material-folders/{id}', 'ContentMaterialFolderController@update')->where('id', '[0-9]+');
    $router->delete('/content-material-folders/{id}', 'ContentMaterialFolderController@destroy')->where('id', '[0-9]+');
    $router->get('/products', 'ProductController@index');
    $router->post('/products', 'ProductController@store');
    $router->put('/products/{id}', 'ProductController@update')->where('id', '[0-9]+');
    $router->delete('/products/{id}', 'ProductController@destroy')->where('id', '[0-9]+');
    $router->get('/copywriting-documents/options', 'CopywritingController@options');
    $router->post('/copywriting-documents/direct-import', 'CopywritingController@directImport');
    $router->post('/copywriting-documents/generate', 'CopywritingController@generate');
    $router->post('/video-workbench/plan', 'VideoWorkbenchController@plan');
    $router->get('/copywriting-documents', 'CopywritingController@index');
    $router->post('/copywriting-documents', 'CopywritingController@store');
    $router->get('/copywriting-documents/{id}', 'CopywritingController@show')->where('id', '[0-9]+');
    $router->put('/copywriting-documents/{id}', 'CopywritingController@update')->where('id', '[0-9]+');
    $router->delete('/copywriting-documents/{id}', 'CopywritingController@destroy')->where('id', '[0-9]+');
    $router->get('/content-sources', 'ContentSourceController@index');
    $router->post('/content-sources/resolve-wechat', 'ContentSourceController@resolveWechat');
    $router->post('/content-sources', 'ContentSourceController@store');
    $router->put('/content-sources/{id}', 'ContentSourceController@update')->where('id', '[0-9]+');
    $router->delete('/content-sources/{id}', 'ContentSourceController@destroy')->where('id', '[0-9]+');
    $router->post('/content-sources/{id}/sync', 'ContentSourceController@sync')->where('id', '[0-9]+');
    $router->get('/content-trends', 'ContentTrendController@index');
    $router->get('/topic-radar', 'TopicRadarController@index');
    $router->post('/topic-radar/rules', 'TopicRadarController@storeRule');
    $router->put('/topic-radar/rules/{id}', 'TopicRadarController@updateRule')->where('id', '[0-9]+');
    $router->delete('/topic-radar/rules/{id}', 'TopicRadarController@destroyRule')->where('id', '[0-9]+');
    $router->post('/topic-radar/scan', 'TopicRadarController@scan');
    $router->get('/topic-radar/runs/{id}', 'TopicRadarController@showRun')->where('id', '[0-9]+');
    $router->post('/topic-radar/runs/{id}/retry', 'TopicRadarController@retryRun')->where('id', '[0-9]+');
    $router->put('/topic-radar/candidates/{id}/status', 'TopicRadarController@updateCandidateStatus')->where('id', '[0-9]+');
    $router->put('/topic-radar/topics/{id}/status', 'TopicRadarController@updateTopicStatus')->where('id', '[0-9]+');

    $router->get('/voice-clone/voices', 'VoiceCloneController@voices');
    $router->post('/voice-clone/voices', 'VoiceCloneController@createVoice');
    $router->post('/voice-clone/tts', 'VoiceCloneController@synthesize');
    $router->get('/voice-gallery', 'VoiceGalleryController@index');
    $router->post('/voice-gallery/{id}/favorite', 'VoiceGalleryController@favorite')->where('id', '[0-9]+');
    $router->delete('/voice-gallery/{id}/favorite', 'VoiceGalleryController@unfavorite')->where('id', '[0-9]+');
    $router->get('/digital-human/config', 'DigitalHumanController@config');
    $router->get('/digital-human/avatars', 'DigitalHumanController@avatars');
    $router->get('/digital-human/voices', 'DigitalHumanController@voices');
    $router->post('/digital-human/videos', 'DigitalHumanController@create');
    $router->get('/digital-human/videos/{videoId}', 'DigitalHumanController@status')->where('videoId', '[A-Za-z0-9_\\-]+');
    $router->get('/talking-head-projects', 'TalkingHeadProjectController@index');
    $router->post('/talking-head-projects', 'TalkingHeadProjectController@store');
    $router->get('/talking-head-projects/{id}', 'TalkingHeadProjectController@show')->where('id', '[0-9]+');
    $router->put('/talking-head-projects/{id}', 'TalkingHeadProjectController@update')->where('id', '[0-9]+');
    $router->delete('/talking-head-projects/{id}', 'TalkingHeadProjectController@destroy')->where('id', '[0-9]+');
    $router->post('/talking-head-projects/{id}/upload', 'TalkingHeadProjectController@upload')->where('id', '[0-9]+');
    $router->post('/talking-head-projects/{id}/rewrite', 'TalkingHeadProjectController@rewrite')->where('id', '[0-9]+');
    $router->post('/talking-head-projects/{id}/transcribe', 'TalkingHeadProjectController@transcribe')->where('id', '[0-9]+');
    $router->post('/talking-head-projects/{id}/motion-plan', 'TalkingHeadProjectController@planMotion')->where('id', '[0-9]+');
    $router->post('/storybook-video/bgm', 'StorybookVideoController@uploadBgm');
    $router->post('/storybook-video/assemble', 'StorybookVideoController@assemble');
    $router->post('/storybook-video/package-assets', 'StorybookVideoController@packageAnimatedAssets');
    $router->post('/animated-storybook-video/shot-video/upload', 'StorybookVideoController@uploadAnimatedShotVideo');
    $router->post('/animated-storybook-video/shot-audio', 'StorybookVideoController@generateShotAudio');
    $router->post('/animated-storybook-video/shot-upscale', 'StorybookVideoController@upscaleAnimatedShot');
    $router->get('/animated-storybook-video/shot-upscale/{taskId}', 'StorybookVideoController@upscaleAnimatedShotStatus');
    $router->post('/animated-storybook-video/shot-video', 'StorybookVideoController@submitAnimatedShot');
    $router->post('/animated-storybook-video/shot-video/status', 'StorybookVideoController@animatedShotStatusWithConfig');
    $router->get('/animated-storybook-video/shot-video/{taskId}', 'StorybookVideoController@animatedShotStatus')->where('taskId', '[A-Za-z0-9_\\-]+');
    $router->post('/animated-storybook-video/story-plan', 'StorybookVideoController@planAnimatedStory');
    $router->post('/animated-storybook-video/first-frame-plan', 'StorybookVideoController@planFirstFrame');
    $router->post('/animated-storybook-video/assemble', 'StorybookVideoController@assembleAnimated');
    $router->post('/animated-storybook-video/package-assets', 'StorybookVideoController@packageAnimatedAssets');

    // AI 获客 - 个性化信息知识库CRUD
    $router->get('personal-info/list', 'UserPersonalInfoController@index');
    $router->get('personal-info/product-knowledge', 'UserPersonalInfoController@productKnowledge');
    $router->post('personal-info/save', 'UserPersonalInfoController@save');
    $router->post('personal-info/delete', 'UserPersonalInfoController@delete');// 删除个性化信息

    // 算力充值
    $router->post('/ai/workflow/recharge', 'AiWorkflowController@recharge'); // 7. 算力充值
    $router->get('/recharge/options', 'RechargeController@options');
    $router->post('/recharge/orders', 'RechargeController@create');
    $router->get('/recharge/orders/pending', 'RechargeController@pending');
    $router->get('/recharge/orders/history', 'RechargeController@history');
    $router->post('/recharge/orders/{outTradeNo}/repay', 'RechargeController@repay')->where('outTradeNo', '[A-Za-z0-9\\-]+');
    $router->get('/recharge/orders/{outTradeNo}', 'RechargeController@show')->where('outTradeNo', '[A-Za-z0-9\\-]+');

    // AI心境 - 档案管理模块
    // 档案管理
    $router->get('/archive/list', 'Archive\ArchiveController@index'); // 档案列表
    $router->post('/archive', 'Archive\ArchiveController@store'); // 创建档案
    $router->get('/archive/{archive}', 'Archive\ArchiveController@show')->where('archive', '[0-9]+'); // 档案详情
    $router->post('/archive/{archive}', 'Archive\ArchiveController@update')->where('archive', '[0-9]+'); // 更新档案
    $router->delete('/archive/{archive}', 'Archive\ArchiveController@destroy')->where('archive', '[0-9]+'); // 删除档案
    // 档案资料管理
    $router->post('/archive/{archive}/data', 'Archive\ArchiveDataController@store')->where('archive', '[0-9]+'); // 创建资料
    $router->get('/archive/data/list/{archive}', 'Archive\ArchiveDataController@index')->where('archive', '[0-9]+'); // 资料列表
    $router->get('/archive/data/{data}', 'Archive\ArchiveDataController@show')->where('data', '[0-9]+'); // 资料详情
    $router->post('/archive/data/{data}', 'Archive\ArchiveDataController@update')->where('data', '[0-9]+'); // 更新资料
    $router->delete('/archive/data/{data}', 'Archive\ArchiveDataController@destroy')->where('data', '[0-9]+'); // 删除资料
    // 测评导入
    $router->post('/archive/import/anps/{archive}', 'Archive\Import@anps')->where('archive', '[0-9]+'); // 青少年学习潜能测评报告 数据导入
    $router->post('/archive/import/ascp/{archive}', 'Archive\Import@ascp')->where('archive', '[0-9]+'); // 青少年生涯发展综合素质测评 数据导入
    // 咨询记录管理
    $router->post('/archive/{archive}/start-analyze', 'Archive\ArchiveController@startAnalyze')->where('archive', '[0-9]+'); // 创建咨询
    $router->get('/archive/analyze/list/{analyze}', 'Archive\ArchiveAnalyzeController@index')->where('analyze', '[0-9]+'); // 咨询列表
    $router->get('/archive/analyze/{analyze}', 'Archive\ArchiveAnalyzeController@show')->where('analyze', '[0-9]+'); // 咨询详情
    $router->post('/archive/analyze/{analyze}/complete', 'Archive\ArchiveAnalyzeController@complete')->where('analyze', '[0-9]+'); // 结束咨询
    $router->post('/archive/analyze/{analyze}/generate-solutions', 'Archive\ArchiveAnalyzeController@generateSolutions')->where('analyze', '[0-9]+'); // 生成咨询方案
    $router->get('/archive/analyze/{analyze}/solutions-status', 'Archive\ArchiveAnalyzeController@solutionsStatus')->where('analyze', '[0-9]+'); // 获取方案状态
    // AI对话管理
    $router->post('/archive/message/create', 'Archive\ArchiveMessageController@create'); // 创建新对话
    $router->get('/archive/message/{message}', 'Archive\ArchiveMessageController@show')->where('message', '[0-9]+'); // 对话详情
    $router->post('/archive/message/{message}/send', 'Archive\ArchiveMessageController@sendMessage')->where('message', '[0-9]+'); // 发送消息
    $router->get('/archive/message/{message}/status', 'Archive\ArchiveMessageController@status')->where('message', '[0-9]+'); // 获取对话状态
    $router->post('/archive/message/{message}/retry', 'Archive\ArchiveMessageController@retry')->where('message', '[0-9]+'); // 重试AI生成
    $router->get('/archive/message/roles', 'Archive\ArchiveMessageController@roles'); // 获取AI角色列表
});
// ------------------------------- 用户中心模块 end


// ------------------------------- 后台管理面板
Route::get('/admin', function () {
    return view('admin');
}); // 管理后台页面
Route::post('/admin/login', '\App\Http\Controllers\Admin\AccountController@login');// 登录接口（无需登录验证）
// 该组内所有接口都要求登录才能访问
Route::group([
    'namespace' => '\App\Http\Controllers\Admin',
    'prefix' => '/api/admin',
    'middleware' => [
        'auth:admin',
    ],
], function (Router $router) {
    $router->post('/password', 'AccountController@changePassword')->middleware('throttle:10,1');
    $router->post('/users', 'UserController@store');
    $router->get('/info', 'AccountController@info'); // 管理员信息
    $router->post('/logout', 'AccountController@logout'); // 登出
    $router->get('/users', 'UserController@index');
    $router->get('/user-transactions', 'UserController@transactions');
    $router->post('/users/{id}/recharge', 'UserController@recharge')->where('id', '[0-9]+');
    $router->get('/recharge-settings', 'RechargeSettingController@index');
    $router->put('/recharge-settings', 'RechargeSettingController@update');
    $router->get('/api-integrations', 'ApiIntegrationController@index');
    $router->post('/api-integrations', 'ApiIntegrationController@store');
    $router->patch('/api-integrations/{id}', 'ApiIntegrationController@update')->where('id', '[0-9]+');
    $router->patch('/api-integrations/{id}/default', 'ApiIntegrationController@setDefault')->where('id', '[0-9]+');
    $router->delete('/api-integrations/{id}', 'ApiIntegrationController@destroy')->where('id', '[0-9]+');
    $router->get('/voice-gallery', 'VoiceGalleryController@index');
    $router->post('/voice-gallery/generate-missing-samples', 'VoiceGalleryController@generateMissingSamples');
    $router->post('/voice-gallery', 'VoiceGalleryController@store');
    $router->patch('/voice-gallery/{id}', 'VoiceGalleryController@update')->where('id', '[0-9]+');
    $router->delete('/voice-gallery/{id}', 'VoiceGalleryController@destroy')->where('id', '[0-9]+');
    $router->get('/ai-gateway/users', 'AiGatewayController@users');
    $router->get('/ai-gateway/api-keys', 'AiGatewayController@apiKeys');
    $router->get('/ai-gateway/logs', 'AiGatewayController@logs');
    $router->get('/ai-gateway/logs/{id}', 'AiGatewayController@logShow')->where('id', '[0-9]+');
    $router->get('/ai-gateway/model-policies', 'AiGatewayController@modelPolicies');
    $router->patch('/ai-gateway/model-policies/{id}', 'AiGatewayController@updateModelPolicy')->where('id', '[0-9]+');
    $router->patch('/ai-gateway/users/{id}/quota', 'AiGatewayController@updateUserLimit')->where('id', '[0-9]+');
    $router->patch('/ai-gateway/users/{id}/disable', 'AiGatewayController@disableUser')->where('id', '[0-9]+');
    $router->patch('/ai-gateway/users/{id}/enable', 'AiGatewayController@enableUser')->where('id', '[0-9]+');
    $router->patch('/ai-gateway/api-keys/{id}/disable', 'AiGatewayController@disableKey')->where('id', '[0-9]+');
    $router->patch('/ai-gateway/api-keys/{id}/enable', 'AiGatewayController@enableKey')->where('id', '[0-9]+');
    $router->get('/orders', 'OrderController@index');
    $router->get('/orders/{id}', 'OrderController@show')->where('id', '[0-9]+');
    $router->get('/shouqianba/status', 'ShouqianbaController@status');
    $router->post('/shouqianba/activate', 'ShouqianbaController@activate');
    $router->post('/shouqianba/checkin', 'ShouqianbaController@checkin');
    $router->post('/shouqianba/orders/{order}/refund', 'ShouqianbaController@refund')->where('order', '[0-9]+');
    $router->get('/shouqianba/logs', 'ShouqianbaController@logs');
});
// ------------------------------- 后台管理面板 end

// ------------------------------- 测评卡模块
Route::get('/testcard', function () {
    return view('testcard');
});
Route::post('/testcard/login', '\App\Http\Controllers\TestCard\Login@index');
Route::get('/testcard/logout', '\App\Http\Controllers\TestCard\Login@logout');
Route::post('/testcard/notify', '\App\Http\Controllers\TestCard\Notify@index');
Route::group([
    'namespace' => '\App\Http\Controllers\TestCard',
    'prefix' => '/testcard',
    'middleware' => [
        'auth:testcard',
    ],
], function (Router $router) {
    $router->get('/index', 'Index@index');
    $router->post('/index', 'Index@index');
    $router->get('/index/start', 'Index@startTest');
    $router->get('/index/report', 'Index@report');
});
// ------------------------------- 测评卡模块 end
Route::get('/award', [\App\Http\Controllers\AwardController::class, 'index']);
Route::get('/award/state', [\App\Http\Controllers\AwardController::class, 'state']);
Route::post('/award/state', [\App\Http\Controllers\AwardController::class, 'update'])->middleware('throttle:30,1');
