<?php

use App\Models\AiApiIntegration;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$count = AiApiIntegration::query()
    ->where('provider', 'yunwu')
    ->update([
        'base_url' => 'https://api.openlux.ai/v1',
        'api_key' => (string) config('ai_gateway.openlux_image_api_key'),
    ]);

fwrite(STDOUT, "Updated {$count} Yunwu integration row(s).\n");
