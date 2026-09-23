<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Http;

$output = storage_path('app/manual-productions/aladdin-jingbei-remake-20260823/audio-cloned');
@mkdir($output, 0777, true);

$voices = [
    'traveler' => [
        'name' => '阿拉丁旅人青年男声（克隆）',
        'voice_id' => 'c96366a82646419bac89ab0928c6a5c9',
    ],
    'genie' => [
        'name' => '阿拉丁灯神男声（克隆）',
        'voice_id' => 'd431f740522d491fa6b405da2631336b',
    ],
];

$lines = [
    ['shot' => 'S02', 'order' => 1, 'role' => 'traveler', 'speed' => 0.92, 'text' => '[breathy] 来杯……[short pause]来杯……'],
    ['shot' => 'S02', 'order' => 2, 'role' => 'genie', 'speed' => 0.96, 'text' => '[emphasis] Sure.'],
    ['shot' => 'S03', 'order' => 1, 'role' => 'traveler', 'speed' => 1.05, 'text' => '[angry] 让你摇了吗？[short pause]这梗都过时了。'],
    ['shot' => 'S03', 'order' => 2, 'role' => 'genie', 'speed' => 0.98, 'text' => '[emphasis] But now, you only have two wishes.'],
    ['shot' => 'S04', 'order' => 1, 'role' => 'traveler', 'speed' => 1.04, 'text' => '[emphasis] 等等，为什么？'],
    ['shot' => 'S04', 'order' => 2, 'role' => 'genie', 'speed' => 0.95, 'text' => '[chuckling] Because you already used one.'],
    ['shot' => 'S05', 'order' => 1, 'role' => 'traveler', 'speed' => 1.06, 'text' => '[excited] 那我再要三百个愿望！'],
    ['shot' => 'S05', 'order' => 2, 'role' => 'genie', 'speed' => 0.92, 'text' => '[sighing] Nice try, but no.'],
    ['shot' => 'S06', 'order' => 1, 'role' => 'traveler', 'speed' => 1.00, 'text' => '[emphasis] 最后一个愿望，我想让你恢复自由，成为凡人。'],
    ['shot' => 'S06', 'order' => 2, 'role' => 'genie', 'speed' => 1.04, 'text' => '[angry] Wait! Did you even ask me?'],
    ['shot' => 'S07', 'order' => 1, 'role' => 'genie', 'speed' => 1.02, 'text' => '[groaning] 真见鬼，当个神仙，被你许成凡人了。'],
    ['shot' => 'S08', 'order' => 1, 'role' => 'traveler', 'speed' => 1.05, 'text' => '[emphasis] 你不是灯神吗？为什么一直跟我说英语，还说得这么好？'],
    ['shot' => 'S08', 'order' => 2, 'role' => 'genie', 'speed' => 1.08, 'text' => '[emphasis] 因为我在鲸贝，跟固定外教一对一练出来的。'],
    ['shot' => 'S08', 'order' => 3, 'role' => 'traveler', 'speed' => 1.05, 'text' => '[excited] 鲸贝？'],
    ['shot' => 'S09', 'order' => 1, 'role' => 'genie', 'speed' => 1.50, 'text' => '[excited] 固定外教，不用抢课；随时随地，打开就能学；每节二十五到三十分钟，短时高频更好坚持；一对一互动，课后督学跟进，还能回放。'],
    ['shot' => 'S10', 'order' => 1, 'role' => 'traveler', 'speed' => 1.05, 'text' => '[excited] 那我的愿望呢？'],
    ['shot' => 'S10', 'order' => 2, 'role' => 'genie', 'speed' => 1.08, 'text' => '[emphasis] 对暗号“阿拉丁神灯”，现在免费了解。'],
];

$integration = App\Models\AiApiIntegration::query()->where('provider', 'fish_audio')->where('enabled', true)->first();
$baseUrl = rtrim((string) ($integration?->base_url ?: config('voice_clone.base_url', 'https://api.fish.audio')), '/');
$apiKey = trim((string) ($integration?->api_key ?: config('voice_clone.api_key', '')));
$model = (string) ($integration?->model ?: config('voice_clone.tts_model', 's2-pro'));
$proxy = trim((string) config('voice_clone.proxy', ''));

if ($apiKey === '') {
    throw new RuntimeException('Fish Audio API key is missing.');
}

$manifest = ['voices' => $voices, 'lines' => []];
foreach ($lines as $line) {
    $filename = sprintf('%s_%02d_%s.mp3', $line['shot'], $line['order'], $line['role']);
    $path = $output.'/'.$filename;
    $voice = $voices[$line['role']];

    $request = Http::connectTimeout(30)->timeout(180)->withToken($apiKey)->withHeaders([
        'Content-Type' => 'application/json',
        'model' => $model,
    ]);
    if ($proxy !== '') {
        $request = $request->withOptions(['proxy' => $proxy]);
    }

    $response = $request->post($baseUrl.'/'.ltrim((string) config('voice_clone.tts_path', '/v1/tts'), '/'), [
        'text' => $line['text'],
        'reference_id' => $voice['voice_id'],
        'temperature' => 0.65,
        'top_p' => 0.7,
        'prosody' => [
            'speed' => $line['speed'],
            'volume' => 0,
            'normalize_loudness' => true,
        ],
        'chunk_length' => 300,
        'normalize' => true,
        'format' => 'mp3',
        'sample_rate' => 44100,
        'mp3_bitrate' => 128,
        'latency' => 'normal',
    ]);

    if (! $response->successful() || $response->body() === '') {
        throw new RuntimeException("TTS failed for {$filename}: HTTP {$response->status()}");
    }

    file_put_contents($path, $response->body());
    $manifest['lines'][] = $line + [
        'file' => $filename,
        'voice_id' => $voice['voice_id'],
    ];
    echo "generated {$filename}\n";
}

file_put_contents(
    $output.'/manifest.json',
    json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
);

echo "output={$output}\n";
