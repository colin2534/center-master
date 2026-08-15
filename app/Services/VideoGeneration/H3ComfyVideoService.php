<?php

namespace App\Services\VideoGeneration;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class H3ComfyVideoService
{
    public function submitImageToVideo(array $input): array
    {
        $prompt = trim((string) ($input['prompt'] ?? ''));
        $firstFrame = trim((string) ($input['first_frame'] ?? ''));
        if ($prompt === '') {
            throw new RuntimeException('H3 video prompt is required.');
        }
        if ($firstFrame === '') {
            throw new RuntimeException('H3 first frame image is required.');
        }

        if ($this->usesPipeline()) {
            return $this->submitPipeline($input, $prompt, $firstFrame);
        }

        $uploaded = $this->uploadImage($firstFrame);
        $promptId = $this->submitPrompt($this->buildImageToVideoPrompt([
            'uploaded_image' => $uploaded['name'],
            'prompt' => $prompt,
            'width' => (int) ($input['width'] ?? 736),
            'height' => (int) ($input['height'] ?? 416),
            'duration' => (float) ($input['duration'] ?? 5),
            'steps' => (int) ($input['steps'] ?? 8),
            'seed' => (int) ($input['seed'] ?? random_int(1, PHP_INT_MAX)),
            'filename_prefix' => (string) ($input['filename_prefix'] ?? 'video/h3_comfy'),
            'native_audio' => (bool) ($input['native_audio'] ?? false),
        ]));

        return [
            'task_id' => $promptId,
            'raw_task_id' => $promptId,
            'status' => 'queued',
            'progress' => 0,
            'model' => 'minimax-h3-comfy',
        ];
    }

    public function status(string $promptId): array
    {
        $promptId = trim($promptId);
        if ($promptId === '') {
            throw new RuntimeException('H3 task ID is required.');
        }

        if ($this->usesPipeline()) {
            return $this->pipelineStatus($promptId);
        }

        $response = $this->http()->get($this->url('/history/'.rawurlencode($promptId)));
        if (! $response->successful()) {
            throw new RuntimeException('H3 task query failed.');
        }

        $history = $response->json();
        $task = is_array($history) ? ($history[$promptId] ?? null) : null;
        if (! is_array($task)) {
            return [
                'task_id' => $promptId,
                'raw_task_id' => $promptId,
                'status' => 'processing',
                'progress' => 50,
                'url' => '',
                'video_url' => '',
                'error' => '',
                'raw_status' => 'processing',
            ];
        }

        $videoUrl = $this->videoUrlFromHistory($task);
        if ($videoUrl === '') {
            return [
                'task_id' => $promptId,
                'raw_task_id' => $promptId,
                'status' => 'failed',
                'progress' => 0,
                'url' => '',
                'video_url' => '',
                'error' => $this->historyError($task) ?: 'H3 task completed without a video result.',
                'raw_status' => 'failed',
            ];
        }

        return [
            'task_id' => $promptId,
            'raw_task_id' => $promptId,
            'status' => 'completed',
            'progress' => 100,
            'url' => $videoUrl,
            'video_url' => $videoUrl,
            'error' => '',
            'raw_status' => 'completed',
        ];
    }

    private function submitPipeline(array $input, string $prompt, string $firstFrame): array
    {
        [$bytes, $name, $mime] = $this->imagePayload($firstFrame);
        $width = (int) ($input['width'] ?? 736);
        $height = (int) ($input['height'] ?? 416);

        $response = $this->pipelineHttp()
            ->attach('first_frame', $bytes, $name, ['Content-Type' => $mime])
            ->post($this->pipelineUrl('/v1/video/generations'), [
                'prompt' => $prompt,
                'width' => $width,
                'height' => $height,
                'duration' => (float) ($input['duration'] ?? 5),
                'steps' => (int) ($input['steps'] ?? 8),
                'seed' => (int) ($input['seed'] ?? random_int(1, PHP_INT_MAX)),
                'orientation' => (string) ($input['orientation'] ?? ($height > $width ? 'portrait' : 'landscape')),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('H3 final video pipeline submission failed.');
        }

        $json = $response->json();
        $taskId = is_array($json) ? trim((string) ($json['task_id'] ?? $json['job_id'] ?? '')) : '';
        if ($taskId === '') {
            throw new RuntimeException('H3 final video pipeline returned no task ID.');
        }

        return [
            'task_id' => $taskId,
            'raw_task_id' => $taskId,
            'status' => 'queued',
            'progress' => 0,
            'model' => 'minimax-h3-1k',
        ];
    }

    private function pipelineStatus(string $taskId): array
    {
        $response = $this->pipelineHttp()->get($this->pipelineUrl('/v1/video/generations/'.rawurlencode($taskId)));
        if (! $response->successful()) {
            throw new RuntimeException('H3 final video pipeline query failed.');
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('H3 final video pipeline returned an invalid response.');
        }

        $rawStatus = strtolower(trim((string) ($json['status'] ?? 'unknown')));
        $status = match ($rawStatus) {
            'completed', 'succeeded', 'success' => 'completed',
            'failed', 'error', 'cancelled', 'canceled' => 'failed',
            default => 'processing',
        };
        $videoUrl = $status === 'completed'
            ? trim((string) ($json['video_url'] ?? $json['url'] ?? ''))
            : '';

        if ($status === 'completed' && $videoUrl === '') {
            $status = 'failed';
        }

        return [
            'task_id' => $taskId,
            'raw_task_id' => $taskId,
            'status' => $status,
            'progress' => $status === 'completed' ? 100 : max(0, min(99, (int) ($json['progress'] ?? 0))),
            'url' => $videoUrl,
            'video_url' => $videoUrl,
            'error' => $status === 'failed'
                ? trim((string) ($json['error'] ?? 'H3 final 1K video generation failed.'))
                : '',
            'raw_status' => $rawStatus,
            'stage' => (string) ($json['stage'] ?? ''),
        ];
    }

    private function uploadImage(string $source): array
    {
        [$bytes, $name, $mime] = $this->imagePayload($source);
        $response = $this->http()
            ->attach('image', $bytes, $name, ['Content-Type' => $mime])
            ->post($this->url('/upload/image'), [
                'overwrite' => 'true',
                'type' => 'input',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('H3 first frame upload failed.');
        }

        $json = $response->json();
        $uploadedName = is_array($json) ? (string) ($json['name'] ?? '') : '';
        if ($uploadedName === '') {
            throw new RuntimeException('H3 first frame upload returned no file name.');
        }

        return [
            'name' => $uploadedName,
            'subfolder' => is_array($json) ? (string) ($json['subfolder'] ?? '') : '',
            'type' => is_array($json) ? (string) ($json['type'] ?? 'input') : 'input',
        ];
    }

    private function submitPrompt(array $prompt): string
    {
        $response = $this->http()->post($this->url('/prompt'), [
            'prompt' => $prompt,
            'client_id' => 'jingbei-h3-'.Str::uuid()->toString(),
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('H3 video task submit failed.');
        }

        $json = $response->json();
        $nodeErrors = is_array($json) ? ($json['node_errors'] ?? []) : [];
        if (is_array($nodeErrors) && count($nodeErrors) > 0) {
            throw new RuntimeException('H3 video task has node errors.');
        }

        $promptId = is_array($json) ? (string) ($json['prompt_id'] ?? '') : '';
        if ($promptId === '') {
            throw new RuntimeException('H3 video task submitted without task ID.');
        }

        return $promptId;
    }

    private function buildImageToVideoPrompt(array $input): array
    {
        $width = $this->multipleOf32((int) $input['width']);
        $height = $this->multipleOf32((int) $input['height']);
        $length = $this->frameLength((float) $input['duration']);
        $steps = max(4, min(30, (int) $input['steps']));
        $seed = max(1, (int) $input['seed']);

        $prompt = [
            '1' => ['class_type' => 'LoadImage', 'inputs' => ['image' => (string) $input['uploaded_image']]],
            '6' => ['class_type' => 'UNETLoader', 'inputs' => ['unet_name' => 'minimax_h3_fl2va_pruned_int8_convrot.safetensors', 'weight_dtype' => 'default']],
            '13' => ['class_type' => 'CLIPLoader', 'inputs' => ['clip_name' => 'qwen3vl_32b_minimax_h3_nvfp4_awq.safetensors', 'type' => 'minimax', 'device' => 'default']],
            '11' => ['class_type' => 'VAELoader', 'inputs' => ['vae_name' => 'minimax_h3_video_vae_fp16.safetensors']],
            '104' => ['class_type' => 'MiniMaxH3ImageToVideo', 'inputs' => [
                'clip' => ['13', 0],
                'vae' => ['11', 0],
                'first_frame' => ['1', 0],
                'prompt' => (string) $input['prompt'],
                'width' => $width,
                'height' => $height,
                'length' => $length,
            ]],
            '15' => ['class_type' => 'RandomNoise', 'inputs' => ['noise_seed' => $seed]],
            '17' => ['class_type' => 'KSamplerSelect', 'inputs' => ['sampler_name' => 'res_multistep']],
            '9' => ['class_type' => 'BasicScheduler', 'inputs' => ['model' => ['6', 0], 'scheduler' => 'simple', 'steps' => $steps, 'denoise' => 1.0]],
            '16' => ['class_type' => 'BasicGuider', 'inputs' => ['model' => ['6', 0], 'conditioning' => ['104', 0]]],
            '14' => ['class_type' => 'SamplerCustomAdvanced', 'inputs' => ['noise' => ['15', 0], 'guider' => ['16', 0], 'sampler' => ['17', 0], 'sigmas' => ['9', 0], 'latent_image' => ['104', 1]]],
            '10' => ['class_type' => 'VAEDecode', 'inputs' => ['samples' => ['14', 0], 'vae' => ['11', 0]]],
            '91' => ['class_type' => 'CreateVideo', 'inputs' => ['images' => ['10', 0], 'fps' => 24, 'bit_depth' => 8]],
            '92' => ['class_type' => 'SaveVideo', 'inputs' => ['video' => ['91', 0], 'filename_prefix' => (string) $input['filename_prefix'], 'format' => 'mp4', 'codec' => 'auto']],
        ];

        if ((bool) ($input['native_audio'] ?? false)) {
            $prompt['24'] = ['class_type' => 'VAELoader', 'inputs' => ['vae_name' => 'minimax_h3_audio_vae_fp32.safetensors']];
            $prompt['23'] = ['class_type' => 'VAEDecodeAudio', 'inputs' => ['samples' => ['14', 0], 'vae' => ['24', 0]]];
            $prompt['91']['inputs']['audio'] = ['23', 0];
        }

        return $prompt;
    }

    private function imagePayload(string $source): array
    {
        if (preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.+)$/s', $source, $matches)) {
            $bytes = base64_decode($matches[2], true);
            if (! is_string($bytes)) {
                throw new RuntimeException('Invalid H3 first frame base64 data.');
            }

            return [$bytes, 'h3_first_frame_'.Str::random(10).'.png', strtolower($matches[1])];
        }

        $bytes = @file_get_contents($source);
        if (! is_string($bytes) || $bytes === '') {
            throw new RuntimeException('Unable to read H3 first frame image.');
        }

        return [$bytes, basename(parse_url($source, PHP_URL_PATH) ?: 'h3_first_frame.png'), 'image/png'];
    }

    private function videoUrlFromHistory(array $task): string
    {
        foreach ((array) ($task['outputs'] ?? []) as $output) {
            foreach (['videos', 'images', 'gifs'] as $key) {
                foreach ((array) ($output[$key] ?? []) as $file) {
                    if (! is_array($file)) {
                        continue;
                    }
                    $filename = (string) ($file['filename'] ?? '');
                    if ($filename === '' || ! str_ends_with(strtolower($filename), '.mp4')) {
                        continue;
                    }

                    return $this->url('/view').'?'.http_build_query([
                        'filename' => $filename,
                        'subfolder' => (string) ($file['subfolder'] ?? ''),
                        'type' => (string) ($file['type'] ?? 'output'),
                    ]);
                }
            }
        }

        return '';
    }

    private function historyError(array $task): string
    {
        $messages = [];
        foreach ((array) ($task['status']['messages'] ?? []) as $message) {
            $encoded = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($encoded)) {
                $messages[] = $encoded;
            }
        }

        return mb_substr(implode("\n", $messages), 0, 500);
    }

    private function frameLength(float $duration): int
    {
        $frames = max(5, (int) round($duration * 24));

        return $frames + ((5 - ($frames % 17) + 17) % 17);
    }

    private function multipleOf32(int $value): int
    {
        return max(32, (int) round($value / 32) * 32);
    }

    private function http(): PendingRequest
    {
        $request = Http::connectTimeout((int) config('services.h3_comfy.connect_timeout', 15))
            ->timeout((int) config('services.h3_comfy.timeout', 300))
            ->acceptJson();

        $token = trim((string) config('services.h3_comfy.token', ''));
        if ($token !== '') {
            $request = $request->withToken($token);
        }

        return $request;
    }

    private function pipelineHttp(): PendingRequest
    {
        $request = Http::connectTimeout((int) config('services.h3_pipeline.connect_timeout', 15))
            ->timeout((int) config('services.h3_pipeline.timeout', 300))
            ->acceptJson();

        $token = trim((string) config('services.h3_pipeline.token', ''));
        if ($token !== '') {
            $request = $request->withToken($token);
        }

        return $request;
    }

    private function usesPipeline(): bool
    {
        return trim((string) config('services.h3_pipeline.base_url', '')) !== '';
    }

    private function pipelineUrl(string $path): string
    {
        $baseUrl = rtrim((string) config('services.h3_pipeline.base_url', ''), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('H3 final video pipeline Base URL is not configured.');
        }

        return $baseUrl.'/'.ltrim($path, '/');
    }

    private function url(string $path): string
    {
        $baseUrl = rtrim((string) config('services.h3_comfy.base_url', ''), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('H3 ComfyUI Base URL is not configured.');
        }

        return $baseUrl.'/'.ltrim($path, '/');
    }
}
