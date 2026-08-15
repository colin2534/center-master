<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$service = app(App\Services\VideoGeneration\H3ComfyVideoService::class);
$root = dirname(__DIR__).'/storage/app/manual-productions/aladdin-jingbei';

@mkdir($root.'/videos', 0777, true);
@mkdir($root.'/prompts', 0777, true);

$shots = [
    4 => [
        'img' => 'S04_first_frame.png',
        'dur' => 3,
        'prompt' => 'Use the confirmed first frame as strict first frame. Purple magical smoke slowly rises from the brass lamp while the beige-robed traveler leans back with amazement. Do not show the genie yet. Keep desert and lamp unchanged.',
    ],
    5 => [
        'img' => 'S05_first_frame.png',
        'dur' => 4,
        'prompt' => 'Use the confirmed first frame as strict first frame. The blue-purple HUMAN genie, upper body with human face and human torso, gold earrings, smoky lower body, floats confidently above the lamp. He crosses arms, raises eyebrows, and looks at the traveler. The traveler reacts with amazement. Do not turn the genie into a round mascot or animal.',
    ],
    6 => [
        'img' => 'S06_first_frame.png',
        'dur' => 3,
        'prompt' => 'Use the confirmed first frame as strict first frame. The beige-robed traveler begins to speak hopefully while holding the lamp. The same blue-purple HUMAN genie with smoky lower body listens carefully, touching his chin and leaning closer. No mascot, no blob.',
    ],
    7 => [
        'img' => 'S07_first_frame.png',
        'dur' => 4,
        'prompt' => 'Use the confirmed first frame as strict first frame. The same blue-purple HUMAN genie with human face and upper body starts a silly left-right dance while floating in purple smoke. The traveler watches in disbelief. Keep the genie human-shaped, not a round mascot.',
    ],
    8 => [
        'img' => 'S08_first_frame.png',
        'dur' => 3,
        'prompt' => 'Use the confirmed first frame as strict first frame. The traveler snaps out of surprise and gestures stop, looking annoyed at the silly dance. The same blue-purple HUMAN genie freezes mid-dance with an awkward smile. Keep the genie human-shaped with smoky lower body, not a round mascot.',
    ],
    9 => [
        'img' => 'S09_first_frame.png',
        'dur' => 3,
        'prompt' => 'Use the confirmed first frame as strict first frame. The same blue-purple HUMAN genie stops dancing, leans forward and calmly explains that only two wishes remain. The traveler looks confused. Keep the lamp, desert, smoke and human genie identity stable.',
    ],
    10 => [
        'img' => 'S10_first_frame.png',
        'dur' => 3,
        'prompt' => 'Use the confirmed first frame as strict first frame. The same blue-purple HUMAN genie shrugs and slowly holds up two fingers with a mischievous smile, explaining there are only two wishes left. The traveler looks stunned. Keep composition stable.',
    ],
    11 => [
        'img' => 'S11_first_frame.png',
        'dur' => 3,
        'prompt' => 'Use the confirmed first frame as strict first frame. The traveler points to himself and asks why, eyes wide with disbelief. The same blue-purple HUMAN genie tilts his head and prepares to answer, smoky lower body floating from the lamp. No mascot, no new character design.',
    ],
    12 => [
        'img' => 'S12_first_frame.png',
        'dur' => 3,
        'prompt' => 'Use the confirmed first frame as strict first frame. The same blue-purple HUMAN genie lightly taps the air as if counting one wish already used. The traveler looks embarrassed and surprised. Keep the action small, comedic, and readable.',
    ],
    13 => [
        'img' => 'S13_first_frame.png',
        'dur' => 3,
        'prompt' => 'Use the confirmed first frame as strict first frame. The traveler eagerly asks for hundreds more wishes, leaning forward with raised hands. The same blue-purple HUMAN genie pauses, unimpressed, one eyebrow raised. Keep the genie human-shaped and blue-purple.',
    ],
    14 => [
        'img' => 'S14_first_frame.png',
        'dur' => 3,
        'prompt' => 'Use the confirmed first frame as strict first frame. The same blue-purple HUMAN genie slowly shakes his head and says no with a dry comic expression. The traveler deflates slightly. Keep desert, lamp, smoke, clothing, and character proportions stable.',
    ],
    15 => [
        'img' => 'S15_first_frame.png',
        'dur' => 4,
        'prompt' => 'Use the confirmed first frame as strict first frame. The traveler speaks sincerely and makes a kind final wish. The same blue-purple HUMAN genie listens, surprised and emotionally touched. Use small facial changes and gentle smoke movement.',
    ],
    16 => [
        'img' => 'S16_first_frame.png',
        'dur' => 4,
        'prompt' => 'Use the confirmed first frame as strict first frame. Blue-purple magical smoke swirls gently around the same HUMAN genie as the transformation begins. His expression shifts from shocked to moved. Do not fully redesign him into another creature; keep the human face and upper body visible.',
    ],
    17 => [
        'img' => 'S17_first_frame.png',
        'dur' => 4,
        'prompt' => 'Use the confirmed first frame as strict first frame. The transformation remains a soft transition: the same blue-purple HUMAN genie lowers closer to the sand while magical smoke settles. He becomes more grounded and humble, but still recognizably the same human genie. No round mascot.',
    ],
    18 => [
        'img' => 'S18_first_frame.png',
        'dur' => 3,
        'prompt' => 'Use the confirmed first frame as strict first frame. The traveler asks why the genie speaks English so well, pointing curiously toward him. The same blue-purple HUMAN genie smiles warmly and prepares to recommend a learning solution. No text.',
    ],
    19 => [
        'img' => 'S19_first_frame.png',
        'dur' => 4,
        'prompt' => 'Use the confirmed first frame as strict first frame. The same blue-purple HUMAN genie warmly recommends an English one-on-one course, gesturing confidently toward the viewer. The traveler listens and nods. No text in image.',
    ],
    20 => [
        'img' => 'S20_first_frame.png',
        'dur' => 4,
        'prompt' => 'Use the confirmed first frame as strict first frame. The same blue-purple HUMAN genie explains fixed foreign teacher and fixed class time with clear confident hand gestures. The traveler listens carefully and nods. Keep it like a warm comedic ad scene, no on-screen text.',
    ],
    21 => [
        'img' => 'S21_first_frame.png',
        'dur' => 4,
        'prompt' => 'Use the confirmed first frame as strict first frame. The same blue-purple HUMAN genie continues explaining short frequent lessons, smiling and counting on his fingers. The traveler looks persuaded. Keep motions restrained and stable for subtitle editing.',
    ],
    22 => [
        'img' => 'S22_first_frame.png',
        'dur' => 4,
        'prompt' => 'Use the confirmed first frame as strict first frame. The same blue-purple HUMAN genie gestures as if describing one-on-one interaction and after-class follow-up. The traveler nods with interest. Keep the lamp and desert scene stable, no text, no logo.',
    ],
    23 => [
        'img' => 'S23_first_frame.png',
        'dur' => 4,
        'prompt' => 'Use the confirmed first frame as strict first frame. Final ad-style closing: the traveler and the same blue-purple HUMAN genie look toward the viewer with friendly sincere expressions. The genie gives a small confident nod, traveler smiles slightly. Leave room for subtitles, no text.',
    ],
];

$manifestPath = $root.'/manifest.json';
$manifest = file_exists($manifestPath) ? json_decode((string) file_get_contents($manifestPath), true) : [];
if (! is_array($manifest)) {
    $manifest = [];
}

foreach ($shots as $idx => $shot) {
    $code = 'S'.str_pad((string) $idx, 2, '0', STR_PAD_LEFT);
    $out = $root.'/videos/'.$code.'_animation.mp4';
    if (file_exists($out) && filesize($out) > 10000) {
        echo "skip {$code} existing\n";
        continue;
    }

    $prompt = 'Vertical 9:16 image-to-video, no native audio. '.$shot['prompt'].' Polished cinematic 3D cartoon comedy advertising style, family friendly, golden desert, no logo, no watermark, no text.';
    file_put_contents($root.'/prompts/'.$code.'_video_prompt.txt', $prompt);
    echo "submit {$code}\n";

    $result = $service->submitImageToVideo([
        'first_frame' => $root.'/images/'.$shot['img'],
        'prompt' => $prompt,
        'width' => 416,
        'height' => 736,
        'duration' => $shot['dur'],
        'steps' => 8,
        'seed' => 253400 + $idx,
        'filename_prefix' => 'aladdin_jingbei/'.$code,
    ]);

    $task = (string) $result['task_id'];
    $entry = [
        'shot' => $idx,
        'task_id' => $task,
        'image' => $shot['img'],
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
