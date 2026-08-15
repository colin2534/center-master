<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$service = app(App\Services\VideoGeneration\H3ComfyVideoService::class);
$root = dirname(__DIR__).'/storage/app/manual-productions/aladdin-jingbei';

@mkdir($root.'/videos_human_fix', 0777, true);
@mkdir($root.'/prompts_human_fix', 0777, true);

$base = 'Vertical 9:16 image-to-video, no native audio. Use the confirmed first frame as strict first frame. Fill the whole frame edge to edge; no white border, no rounded card border, no letterbox. The former genie has already become a mortal human man: warm tan skin, black topknot hair, thick eyebrows, small goatee, simple beige desert clothes, real legs and sandals on sand. He must not turn blue-purple again, must not float, must not have a smoky lower body, must not become a mascot. Keep the traveler, brass lamp, golden desert, cinematic 3D cartoon advertising style, no text, no logo, no watermark. ';

$shots = [
    17 => [
        'dur' => 4,
        'prompt' => 'The transformation has just finished. The mortal former genie kneels on the sand, surprised and grateful, touching his chest. The traveler looks amazed while holding the lamp.',
    ],
    18 => [
        'dur' => 3,
        'prompt' => 'The traveler asks why he speaks English so well, pointing curiously. The mortal former genie smiles warmly, ready to answer.',
    ],
    19 => [
        'dur' => 4,
        'prompt' => 'The mortal former genie recommends Jingbei one-on-one foreign teacher English lessons with confident friendly gestures. The traveler listens and nods.',
    ],
    20 => [
        'dur' => 4,
        'prompt' => 'The mortal former genie explains fixed foreign teacher and fixed class time, counting clearly on his fingers. The traveler pays attention.',
    ],
    21 => [
        'dur' => 4,
        'prompt' => 'The mortal former genie explains short frequent lessons of 25 to 30 minutes, making concise reassuring hand gestures. The traveler looks persuaded.',
    ],
    22 => [
        'dur' => 4,
        'prompt' => 'The mortal former genie explains one-on-one interaction, after-class follow-up, and replay review with calm professional gestures. The traveler nods.',
    ],
    23 => [
        'dur' => 4,
        'prompt' => 'Final closing shot. The mortal former genie and the traveler face the viewer with sincere friendly expressions. The former genie gives a confident nod, leaving room for subtitles.',
    ],
];

$manifestPath = $root.'/manifest_human_fix.json';
$manifest = file_exists($manifestPath) ? json_decode((string) file_get_contents($manifestPath), true) : [];
if (! is_array($manifest)) {
    $manifest = [];
}

foreach ($shots as $idx => $shot) {
    $code = 'S'.str_pad((string) $idx, 2, '0', STR_PAD_LEFT);
    $out = $root.'/videos_human_fix/'.$code.'_animation.mp4';
    if (file_exists($out) && filesize($out) > 10000) {
        echo "skip {$code} existing\n";
        continue;
    }

    $prompt = $base.$shot['prompt'];
    file_put_contents($root.'/prompts_human_fix/'.$code.'_video_prompt.txt', $prompt);
    echo "submit {$code}\n";

    $result = $service->submitImageToVideo([
        'first_frame' => $root.'/images/'.$code.'_human_first_frame.png',
        'prompt' => $prompt,
        'width' => 416,
        'height' => 736,
        'duration' => $shot['dur'],
        'steps' => 8,
        'seed' => 305700 + $idx,
        'filename_prefix' => 'aladdin_jingbei_human_fix/'.$code,
    ]);

    $task = (string) $result['task_id'];
    $entry = [
        'shot' => $idx,
        'task_id' => $task,
        'image' => $code.'_human_first_frame.png',
        'video' => basename($out),
        'status' => 'processing',
    ];

    for ($i = 0; $i < 120; $i++) {
        sleep($i === 0 ? 5 : 8);
        $status = $service->status($task);
        echo date('H:i:s').' '.$code.' '.($status['status'] ?? '').' '.($status['progress'] ?? 0)."\n";

        if (! empty($status['video_url'])) {
            $bytes = file_get_contents((string) $status['video_url']);
            file_put_contents($out, $bytes);
            echo 'saved '.$code.' '.strlen((string) $bytes)."\n";
            $entry['status'] = 'completed';
            $entry['url'] = (string) $status['video_url'];
            $entry['bytes'] = strlen((string) $bytes);
            break;
        }

        if (($status['status'] ?? '') === 'failed') {
            $entry['status'] = 'failed';
            $entry['error'] = (string) ($status['error'] ?? '');
            break;
        }
    }

    $manifest[] = $entry;
    file_put_contents($manifestPath, json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
}

echo "done\n";
