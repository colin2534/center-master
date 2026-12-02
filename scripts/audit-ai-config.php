<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$output = ['environment'=>app()->environment(), 'config_cached'=>app()->configurationIsCached()];
foreach (['default_chat_model','default_image_model','default_video_model','default_vision_model','storybook_plan_model','storybook_plan_provider','video_workbench_plan_model','video_workbench_plan_fallback_model'] as $name) {
    $output['defaults'][$name] = config('ai_gateway.'.$name);
}
foreach (['yunwu','openlux_image','toapis','youkou','deepseek','minimax'] as $provider) {
    $base = config('ai_gateway.'.$provider.'_base_url');
    $output['environment_providers'][$provider] = ['base_url'=>$base,'credential_present'=>filled(config('ai_gateway.'.$provider.'_api_key'))];
}
$output['environment_providers']['fish_audio']=['base_url'=>config('voice_clone.base_url'),'model'=>config('voice_clone.tts_model'),'credential_present'=>filled(config('voice_clone.api_key'))];
$output['local_services']=['h3_comfy'=>config('services.h3_comfy.base_url'),'h3_pipeline'=>config('services.h3_pipeline.base_url')];
foreach (['ai_api_integrations','ai_api_integration_models','ai_gateway_model_policies'] as $table) {
    if (!Illuminate\Support\Facades\Schema::hasTable($table)) continue;
    $columns = match ($table) {
        'ai_api_integrations'=>['id','category','name','provider','base_url','model','endpoint_path','enabled','is_default'],
        'ai_api_integration_models'=>['integration_id','model','upstream_model','enabled','is_default'],
        default=>['model','provider','upstream_model','type','enabled'],
    };
    $query=Illuminate\Support\Facades\DB::table($table)->select($columns);
    if($table==='ai_api_integrations') $query->selectRaw("CASE WHEN api_key IS NOT NULL AND api_key <> '' THEN 1 ELSE 0 END AS credential_present");
    $output[$table]=$query->get()->toArray();
}
echo json_encode($output,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT).PHP_EOL;
