<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\ContentSources\DouyinMediaUrlSelector;
use Illuminate\Support\Facades\Http;

$shareUrl = $argv[1] ?? 'https://v.douyin.com/5oMafkSfaK8/';
$fallbackAwemeId = $argv[2] ?? '7668993889910529131';
$outputName = trim((string) ($argv[3] ?? 'reference-douyin'));
$outputName = preg_replace('/[^A-Za-z0-9._-]+/', '-', $outputName) ?: 'reference-douyin';
$root = storage_path('app/manual-productions/'.$outputName);
@mkdir($root, 0777, true);

$apiKey = (string) config('services.tikhub.api_key');
$baseUrl = rtrim((string) config('services.tikhub.base_url'), '/');
if ($apiKey === '' || $baseUrl === '') {
    fwrite(STDERR, "TikHub config is missing.\n");
    exit(1);
}

$response = Http::acceptJson()
    ->withToken($apiKey)
    ->connectTimeout(15)
    ->timeout(60)
    ->retry(1, 500, throw: false)
    ->get($baseUrl.'/api/v1/hybrid/video_data', ['url' => $shareUrl]);

$body = $response->json() ?: [];
file_put_contents($root.'/raw-response.json', json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

if (!$response->successful() || (int) ($body['code'] ?? 200) !== 200) {
    fwrite(STDERR, "Parse failed: HTTP ".$response->status()."\n");
    fwrite(STDERR, json_encode([
        'code' => $body['code'] ?? null,
        'message' => $body['message'] ?? $body['msg'] ?? null,
    ], JSON_UNESCAPED_UNICODE)."\n");
    exit(1);
}

$item = $body['data'] ?? [];
for ($i = 0; $i < 5; $i++) {
    if (isset($item['aweme_id']) || isset($item['desc']) || isset($item['video'])) {
        break;
    }
    foreach (['data', 'aweme_detail', 'item'] as $key) {
        if (is_array($item[$key] ?? null) && !array_is_list($item[$key])) {
            $item = $item[$key];
            continue 2;
        }
    }
    break;
}

file_put_contents($root.'/item.json', json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

$selector = app(DouyinMediaUrlSelector::class);
$candidates = [];
foreach ($selector->candidates($item) as $candidate) {
    if (is_string($candidate['url'] ?? null) && $candidate['url'] !== '') {
        $candidates[] = $candidate;
    }
}
foreach ($selector->preferredPreviewUrls($item) as $url) {
    $candidates[] = ['url' => $url, 'size' => null, 'bit_rate' => null, 'width' => null];
}

$seen = [];
$candidates = array_values(array_filter($candidates, function (array $candidate) use (&$seen): bool {
    $url = $candidate['url'] ?? null;
    if (!is_string($url) || $url === '' || isset($seen[$url])) {
        return false;
    }
    $seen[$url] = true;
    return true;
}));

file_put_contents($root.'/candidates.json', json_encode($candidates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

$title = (string) (data_get($item, 'desc') ?: data_get($item, 'title') ?: 'douyin-reference');
$summary = [
    'aweme_id' => (string) (data_get($item, 'aweme_id') ?: data_get($item, 'id') ?: $fallbackAwemeId),
    'title' => $title,
    'author' => (string) data_get($item, 'author.nickname', ''),
    'duration_ms' => data_get($item, 'video.duration'),
    'candidate_count' => count($candidates),
];
file_put_contents($root.'/summary.json', json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

if ($candidates === [] && $summary['aweme_id'] !== '') {
    $hq = Http::acceptJson()
        ->withToken($apiKey)
        ->connectTimeout(15)
        ->timeout(60)
        ->retry(1, 500, throw: false)
        ->get($baseUrl.'/api/v1/douyin/web/fetch_video_high_quality_play_url', [
            'aweme_id' => $summary['aweme_id'],
            'share_url' => $shareUrl,
            'region' => 'CN',
        ]);

    $hqBody = $hq->json() ?: [];
    file_put_contents($root.'/high-quality-response.json', json_encode($hqBody, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    $hqData = is_array(data_get($hqBody, 'data.data')) ? data_get($hqBody, 'data.data') : (array) data_get($hqBody, 'data', []);
    foreach ([
        'original_video_url',
        'data.original_video_url',
        'video.original_video_url',
        'video_data.original_video_url',
        'video_url',
        'url',
    ] as $path) {
        $url = data_get($hqData, $path);
        if (is_string($url) && $url !== '') {
            $candidates[] = ['url' => $url, 'size' => data_get($hqData, 'file_size'), 'bit_rate' => null, 'width' => null];
        }
    }

    file_put_contents($root.'/candidates.json', json_encode($candidates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
}

$headers = [
    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126 Safari/537.36',
    'Referer' => 'https://www.douyin.com/',
];

$downloaded = false;
foreach ($candidates as $index => $candidate) {
    $url = (string) $candidate['url'];
    $target = $root.'/reference-video.mp4';
    $part = $target.'.part';
    @unlink($part);

    echo "try candidate ".($index + 1)."/".count($candidates)."\n";
    $download = Http::connectTimeout(10)
        ->timeout(120)
        ->withHeaders($headers)
        ->sink($part)
        ->get($url);

    if ($download->successful() && is_file($part) && filesize($part) > 1024 * 100) {
        rename($part, $target);
        $downloaded = true;
        file_put_contents($root.'/selected-url.txt', $url);
        break;
    }

    @unlink($part);
}

if (!$downloaded) {
    fwrite(STDERR, "No candidate could be downloaded.\n");
    exit(2);
}

echo json_encode($summary + [
    'saved_to' => $root.'/reference-video.mp4',
    'bytes' => filesize($root.'/reference-video.mp4'),
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n";
