<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$controller = app(App\Http\Controllers\User\StorybookVideoController::class);
$api = (new ReflectionMethod($controller, 'animatedStoryPlanApiConfig'))->invoke($controller);
$integration = App\Models\AiApiIntegration::query()->where('category','chat')->where('enabled',true)->get(['model','is_default']);
echo json_encode(['configured_model'=>$api['model'],'chat_integrations'=>$integration], JSON_UNESCAPED_UNICODE).PHP_EOL;
$result = (new ReflectionMethod($controller, 'requestAnimatedStoryPlanJson'))->invoke($controller, $api, [['role'=>'user','content'=>'只返回 {"ok":true}。']], 16, false);
echo json_encode(['decoded'=>$result['decoded']],JSON_UNESCAPED_UNICODE).PHP_EOL;
