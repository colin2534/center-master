<?php

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php smoke-h3-pipeline-laravel.php <app-root> <task-id>\n");
    exit(1);
}

$root = rtrim($argv[1], DIRECTORY_SEPARATOR);
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$baseUrl = (string) config('services.h3_pipeline.base_url');
$token = (string) config('services.h3_pipeline.token');
$result = app(App\Services\VideoGeneration\H3ComfyVideoService::class)->status($argv[2]);

echo json_encode([
    'configured' => $baseUrl !== '' && $token !== '',
    'status' => $result['status'] ?? '',
    'progress' => $result['progress'] ?? 0,
    'has_final_url' => str_contains((string) ($result['video_url'] ?? ''), '/v1/video/files/'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL;
