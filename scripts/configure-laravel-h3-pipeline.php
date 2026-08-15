<?php

if ($argc !== 4) {
    fwrite(STDERR, "Usage: php configure-laravel-h3-pipeline.php <env-file> <token-file> <base-url>\n");
    exit(1);
}

[$script, $envFile, $tokenFile, $baseUrl] = $argv;
$content = file_get_contents($envFile);
$token = trim((string) file_get_contents($tokenFile));

if (! is_string($content) || $content === '' || $token === '' || trim($baseUrl) === '') {
    fwrite(STDERR, "Invalid pipeline configuration input.\n");
    exit(1);
}

$values = [
    'H3_PIPELINE_BASE_URL' => rtrim(trim($baseUrl), '/'),
    'H3_PIPELINE_TOKEN' => $token,
    'H3_PIPELINE_CONNECT_TIMEOUT' => '15',
    'H3_PIPELINE_TIMEOUT' => '300',
];

foreach ($values as $key => $value) {
    $line = $key.'='.$value;
    $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
    if (preg_match($pattern, $content) === 1) {
        $content = preg_replace($pattern, $line, $content);
    } else {
        $content = rtrim($content).PHP_EOL.$line.PHP_EOL;
    }
}

file_put_contents($envFile, $content, LOCK_EX);
