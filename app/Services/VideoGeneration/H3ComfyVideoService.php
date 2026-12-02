<?php

namespace App\Services\VideoGeneration;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class H3ComfyVideoService
{
    private ?array $route = null;

    public function withRoute(array $route): self
    {
        $instance = clone $this;
        $instance->route = $route;
        return $instance;
    }

    private function routeConfig(): array
    {
        if ($this->route !== null) return $this->route;
        $integration = \App\Models\AiApiIntegration::requireDefault('video_local');
        return ['base_url' => $integration->base_url, 'api_key' => (string) $integration->api_key,
            'transport' => str_starts_with((string) $integration->endpoint_path, '/v1/video/') ? 'h3_pipeline' : 'comfy'];
    }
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
        $audioNames = [];
        foreach ($this->normalizePayloadList($input['reference_audios'] ?? []) as $index => $source) {
            $audioNames[] = $this->stageLocalReference($source, 'reference_audio_'.$index.'.mp3', 'audio/mpeg');
        }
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
            'reference_audios' => $audioNames,
        ]));

        return [
            'task_id' => $promptId,
            'raw_task_id' => $promptId,
            'status' => 'queued',
            'progress' => 0,
            'model' => 'minimax-h3-comfy',
        ];
    }

    public function submitReferenceToVideo(array $input): array
    {
        $prompt = trim((string) ($input['prompt'] ?? ''));
        if ($prompt === '') {
            throw new RuntimeException('H3 reference video prompt is required.');
        }
        $images = $this->normalizePayloadList($input['reference_images'] ?? []);
        $videos = $this->normalizePayloadList($input['reference_videos'] ?? []);
        $audios = $this->normalizePayloadList($input['reference_audios'] ?? []);
        if (count($images) > 9 || count($videos) > 3 || count($audios) > 3 || (count($images) + count($videos) + count($audios)) > 12) {
            throw new RuntimeException('H3 reference file limit exceeded.');
        }

        if (! $this->usesPipeline()) {
            if (count($videos) > 0) {
                throw new RuntimeException('Local H3 storybook currently supports image and audio references only.');
            }
            $imageNames = [];
            foreach ($images as $index => $source) {
                $imageNames[] = $this->stageLocalReference($source, 'reference_image_'.$index.'.png', 'image/png');
            }
            $audioNames = [];
            foreach ($audios as $index => $source) {
                $audioNames[] = $this->stageLocalReference($source, 'reference_audio_'.$index.'.mp3', 'audio/mpeg');
            }
            $promptId = $this->submitPrompt($this->buildReferenceToVideoPrompt([
                'reference_images' => $imageNames,
                'reference_audios' => $audioNames,
                'prompt' => $prompt,
                'width' => (int) ($input['width'] ?? 736),
                'height' => (int) ($input['height'] ?? 416),
                'duration' => (float) ($input['duration'] ?? 5),
                'steps' => (int) ($input['steps'] ?? 8),
                'seed' => (int) ($input['seed'] ?? random_int(1, PHP_INT_MAX)),
                'filename_prefix' => (string) ($input['filename_prefix'] ?? 'video/h3_local_storybook'),
            ]));

            return [
                'task_id' => $promptId,
                'raw_task_id' => $promptId,
                'status' => 'queued',
                'progress' => 0,
                'model' => 'minimax-h3-local-reference',
            ];
        }

        $width = (int) ($input['width'] ?? 736);
        $height = (int) ($input['height'] ?? 416);
        $request = $this->pipelineHttp();

        foreach ($images as $index => $source) {
            [$bytes, $name, $mime] = $this->filePayload($source, 'h3_reference_image_'.$index.'.png', 'image/png');
            $request = $request->attach('ref_images', $bytes, $name, ['Content-Type' => $mime]);
        }
        foreach ($videos as $index => $source) {
            [$bytes, $name, $mime] = $this->filePayload($source, 'h3_reference_video_'.$index.'.mp4', 'video/mp4');
            $request = $request->attach('ref_videos', $bytes, $name, ['Content-Type' => $mime]);
        }
        foreach ($audios as $index => $source) {
            [$bytes, $name, $mime] = $this->filePayload($source, 'h3_reference_audio_'.$index.'.mp3', 'audio/mpeg');
            $request = $request->attach('ref_audios', $bytes, $name, ['Content-Type' => $mime]);
        }

        $response = $request->post($this->pipelineUrl('/v1/video/reference-generations'), [
            'prompt' => $prompt,
            'width' => $width,
            'height' => $height,
            'duration' => (float) ($input['duration'] ?? 5),
            'steps' => (int) ($input['steps'] ?? 8),
            'seed' => (int) ($input['seed'] ?? random_int(1, PHP_INT_MAX)),
            'orientation' => (string) ($input['orientation'] ?? ($height > $width ? 'portrait' : 'landscape')),
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('H3 reference video pipeline submission failed.');
        }

        $json = $response->json();
        $taskId = is_array($json) ? trim((string) ($json['task_id'] ?? $json['job_id'] ?? '')) : '';
        if ($taskId === '') {
            throw new RuntimeException('H3 reference video pipeline returned no task ID.');
        }

        return [
            'task_id' => $taskId,
            'raw_task_id' => $taskId,
            'status' => 'queued',
            'progress' => 0,
            'model' => 'minimax-h3-ref2va-2k',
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
            'model' => 'minimax-h3-2k',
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
                ? trim((string) ($json['error'] ?? 'H3 final 2K video generation failed.'))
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
            '128' => ['class_type' => 'LoraLoaderModelOnly', 'inputs' => ['model' => ['6', 0], 'lora_name' => 'minimax_h3_turbo_4step_ema_ckpt850_pruned_comfyui.safetensors', 'strength_model' => 1.0]],
            '129' => ['class_type' => 'MiniMaxH3SigmaShift', 'inputs' => ['model' => ['128', 0], 'shift_video' => 12.0, 'shift_audio' => 5.0]],
            '112' => ['class_type' => 'EasyCache', 'inputs' => ['model' => ['129', 0], 'reuse_threshold' => 0.3, 'start_percent' => 0.2, 'end_percent' => 0.9, 'verbose' => false]],
            '125' => ['class_type' => 'ModelPreviewOverrideKJ', 'inputs' => ['model' => ['112', 0], 'max_resolution' => 512, 'jpeg_quality' => 80, 'suppress_default_preview' => true, 'preview_frames' => 12, 'preview_fps' => 12, 'tiny_vae' => 'taeh3.safetensors']],
            '13' => ['class_type' => 'CLIPLoader', 'inputs' => ['clip_name' => 'qwen3vl_32b_minimax_h3_nvfp4_awq.safetensors', 'type' => 'minimax', 'device' => 'default']],
            '11' => ['class_type' => 'VAELoader', 'inputs' => ['vae_name' => 'minimax_h3_video_vae_int8_convrot.safetensors']],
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
            '9' => ['class_type' => 'BasicScheduler', 'inputs' => ['model' => ['125', 0], 'scheduler' => 'simple', 'steps' => $steps, 'denoise' => 1.0]],
            '16' => ['class_type' => 'BasicGuider', 'inputs' => ['model' => ['125', 0], 'conditioning' => ['104', 0]]],
            '14' => ['class_type' => 'SamplerCustomAdvanced', 'inputs' => ['noise' => ['15', 0], 'guider' => ['16', 0], 'sampler' => ['17', 0], 'sigmas' => ['9', 0], 'latent_image' => ['104', 1]]],
            '10' => ['class_type' => 'VAEDecode', 'inputs' => ['samples' => ['14', 0], 'vae' => ['11', 0]]],
            '91' => ['class_type' => 'CreateVideo', 'inputs' => ['images' => ['10', 0], 'fps' => 24, 'bit_depth' => 8]],
            '92' => ['class_type' => 'SaveVideo', 'inputs' => ['video' => ['91', 0], 'filename_prefix' => (string) $input['filename_prefix'], 'format' => 'mp4', 'codec' => 'auto']],
        ];

        $conditioning = ['104', 0];
        foreach ((array) ($input['reference_audios'] ?? []) as $index => $name) {
            $prompt['24'] ??= ['class_type' => 'VAELoader', 'inputs' => ['vae_name' => 'minimax_h3_audio_vae_fp32.safetensors']];
            $audioNode = (string) (401 + $index);
            $guideNode = (string) (501 + $index);
            $prompt[$audioNode] = ['class_type' => 'LoadAudio', 'inputs' => ['audio' => $name]];
            $prompt[$guideNode] = ['class_type' => 'MiniMaxH3AddGuide', 'inputs' => [
                'positive' => $conditioning,
                'latent' => ['104', 1],
                'frame_idx' => 0,
                'audio_vae' => ['24', 0],
                'audio' => [$audioNode, 0],
            ]];
            $conditioning = [$guideNode, 0];
        }
        $prompt['16']['inputs']['conditioning'] = $conditioning;

        if ((bool) ($input['native_audio'] ?? false) || ! empty($input['reference_audios'])) {
            $prompt['24'] = ['class_type' => 'VAELoader', 'inputs' => ['vae_name' => 'minimax_h3_audio_vae_fp32.safetensors']];
            $prompt['23'] = ['class_type' => 'VAEDecodeAudio', 'inputs' => ['samples' => ['14', 0], 'vae' => ['24', 0]]];
            $prompt['91']['inputs']['audio'] = ['23', 0];
        }

        return $prompt;
    }

    private function buildReferenceToVideoPrompt(array $input): array
    {
        $length = $this->frameLength((float) $input['duration']);
        $workflow = [
            '6' => ['class_type' => 'UNETLoader', 'inputs' => ['unet_name' => 'minimax_h3_ref2va_pruned_int8_convrot.safetensors', 'weight_dtype' => 'default']],
            '128' => ['class_type' => 'LoraLoaderModelOnly', 'inputs' => ['model' => ['6', 0], 'lora_name' => 'minimax_h3_turbo_4step_ema_ckpt850_pruned_comfyui.safetensors', 'strength_model' => 1.0]],
            '129' => ['class_type' => 'MiniMaxH3SigmaShift', 'inputs' => ['model' => ['128', 0], 'shift_video' => 12.0, 'shift_audio' => 5.0]],
            '13' => ['class_type' => 'CLIPLoader', 'inputs' => ['clip_name' => 'qwen3vl_32b_minimax_h3_nvfp4_awq.safetensors', 'type' => 'minimax', 'device' => 'default']],
            '11' => ['class_type' => 'VAELoader', 'inputs' => ['vae_name' => 'minimax_h3_video_vae_int8_convrot.safetensors']],
            '24' => ['class_type' => 'VAELoader', 'inputs' => ['vae_name' => 'minimax_h3_audio_vae_fp32.safetensors']],
            '104' => ['class_type' => 'MiniMaxH3ReferenceToVideo', 'inputs' => [
                'clip' => ['13', 0], 'vae' => ['11', 0], 'audio_vae' => ['24', 0],
                'prompt' => (string) $input['prompt'],
                'width' => $this->multipleOf32((int) $input['width']),
                'height' => $this->multipleOf32((int) $input['height']),
                'length' => $length,
                'ref_image_size' => 'match',
            ]],
            '15' => ['class_type' => 'RandomNoise', 'inputs' => ['noise_seed' => max(1, (int) $input['seed'])]],
            '17' => ['class_type' => 'KSamplerSelect', 'inputs' => ['sampler_name' => 'res_multistep']],
            '9' => ['class_type' => 'BasicScheduler', 'inputs' => ['model' => ['129', 0], 'scheduler' => 'simple', 'steps' => max(4, min(30, (int) $input['steps'])), 'denoise' => 1.0]],
            '16' => ['class_type' => 'BasicGuider', 'inputs' => ['model' => ['129', 0], 'conditioning' => ['104', 0]]],
            '14' => ['class_type' => 'SamplerCustomAdvanced', 'inputs' => ['noise' => ['15', 0], 'guider' => ['16', 0], 'sampler' => ['17', 0], 'sigmas' => ['9', 0], 'latent_image' => ['104', 1]]],
            '10' => ['class_type' => 'VAEDecode', 'inputs' => ['samples' => ['14', 0], 'vae' => ['11', 0]]],
            '23' => ['class_type' => 'VAEDecodeAudio', 'inputs' => ['samples' => ['14', 0], 'vae' => ['24', 0]]],
            '91' => ['class_type' => 'CreateVideo', 'inputs' => ['images' => ['10', 0], 'audio' => ['23', 0], 'fps' => 24, 'bit_depth' => 8]],
            '92' => ['class_type' => 'SaveVideo', 'inputs' => ['video' => ['91', 0], 'filename_prefix' => (string) $input['filename_prefix'], 'format' => 'mp4', 'codec' => 'auto']],
        ];

        foreach ((array) $input['reference_images'] as $index => $name) {
            $node = (string) (201 + $index);
            $workflow[$node] = ['class_type' => 'LoadImage', 'inputs' => ['image' => $name]];
            // ComfyUI V3 expands these dotted dynamic input names during execution.
            $workflow['104']['inputs']['ref_images.ref_image_'.$index] = [$node, 0];
        }

        $conditioning = ['104', 0];
        foreach ((array) $input['reference_audios'] as $index => $name) {
            $audioNode = (string) (401 + $index);
            $guideNode = (string) (501 + $index);
            $workflow[$audioNode] = ['class_type' => 'LoadAudio', 'inputs' => ['audio' => $name]];
            $workflow[$guideNode] = ['class_type' => 'MiniMaxH3AddGuide', 'inputs' => [
                'positive' => $conditioning,
                'latent' => ['104', 1],
                'frame_idx' => 0,
                'audio_vae' => ['24', 0],
                'audio' => [$audioNode, 0],
            ]];
            $conditioning = [$guideNode, 0];
        }
        $workflow['16']['inputs']['conditioning'] = $conditioning;

        return $workflow;
    }

    private function stageLocalReference(string $source, string $fallbackName, string $fallbackMime): string
    {
        [$bytes, $name, $mime] = $this->filePayload($source, $fallbackName, $fallbackMime);
        $extension = pathinfo($name, PATHINFO_EXTENSION) ?: pathinfo($fallbackName, PATHINFO_EXTENSION);
        $relative = 'h3_local/'.Str::lower(Str::random(16)).'.'.$extension;
        $inputRoot = trim((string) config('services.h3_comfy.input_path', ''));
        if ($inputRoot !== '') {
            $target = rtrim($inputRoot, '/\\').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $directory = dirname($target);
            if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
                throw new RuntimeException('Unable to create local H3 input directory.');
            }
            if (file_put_contents($target, $bytes) === false) {
                throw new RuntimeException('Unable to stage local H3 reference file.');
            }

            return $relative;
        }

        $response = $this->http()
            ->attach('image', $bytes, basename($relative), ['Content-Type' => $mime])
            ->post($this->url('/upload/image'), ['overwrite' => 'true', 'type' => 'input']);
        if (! $response->successful()) {
            throw new RuntimeException('H3 reference upload failed.');
        }

        return trim((string) data_get($response->json(), 'name', basename($relative)));
    }

    private function imagePayload(string $source): array
    {
        return $this->filePayload($source, 'h3_first_frame_'.Str::random(10).'.png', 'image/png');
    }

    private function filePayload(string $source, string $fallbackName, string $fallbackMime): array
    {
        if (preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.+)$/s', $source, $matches)) {
            $bytes = base64_decode($matches[2], true);
            if (! is_string($bytes)) {
                throw new RuntimeException('Invalid H3 base64 data.');
            }

            return [$bytes, $fallbackName, strtolower($matches[1])];
        }

        if (preg_match('/^data:([a-zA-Z0-9.+-]+\/[a-zA-Z0-9.+-]+);base64,(.+)$/s', $source, $matches)) {
            $bytes = base64_decode($matches[2], true);
            if (! is_string($bytes)) {
                throw new RuntimeException('Invalid H3 base64 data.');
            }

            return [$bytes, $fallbackName, strtolower($matches[1])];
        }

        $localPath = $this->localPublicReferencePath($source);
        $bytes = $localPath !== null ? @file_get_contents($localPath) : @file_get_contents($source);
        if (! is_string($bytes) || $bytes === '') {
            throw new RuntimeException('Unable to read H3 reference file: '.mb_substr($source, 0, 160));
        }

        return [$bytes, basename(parse_url($source, PHP_URL_PATH) ?: $fallbackName), $fallbackMime];
    }

    private function localPublicReferencePath(string $source): ?string
    {
        $host = strtolower((string) parse_url($source, PHP_URL_HOST));
        $appHost = strtolower((string) parse_url((string) config('app.url', ''), PHP_URL_HOST));
        if ($host !== '' && ! in_array($host, array_filter(['127.0.0.1', 'localhost', $appHost]), true)) {
            return null;
        }
        $urlPath = rawurldecode((string) parse_url($source, PHP_URL_PATH));
        if (! str_starts_with($urlPath, '/uploads/')) {
            return null;
        }
        $relative = ltrim(str_replace(['../', '..\\'], '', $urlPath), '/');
        $candidate = public_path(str_replace('/', DIRECTORY_SEPARATOR, $relative));

        return is_file($candidate) ? $candidate : null;
    }

    private function normalizePayloadList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($item) => trim((string) $item),
            $value
        ), fn (string $item) => $item !== ''));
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

        $token = trim((string) ($this->routeConfig()['api_key'] ?? ''));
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

        $token = trim((string) ($this->routeConfig()['api_key'] ?? ''));
        if ($token !== '') {
            $request = $request->withToken($token);
        }

        return $request;
    }

    private function usesPipeline(): bool
    {
        return ($this->routeConfig()['transport'] ?? 'comfy') === 'h3_pipeline';
    }

    private function pipelineUrl(string $path): string
    {
        $baseUrl = rtrim((string) $this->routeConfig()['base_url'], '/');
        if ($baseUrl === '') {
            throw new RuntimeException('H3 final video pipeline Base URL is not configured.');
        }

        return $baseUrl.'/'.ltrim($path, '/');
    }

    private function url(string $path): string
    {
        $baseUrl = rtrim((string) $this->routeConfig()['base_url'], '/');
        if ($baseUrl === '') {
            throw new RuntimeException('H3 ComfyUI Base URL is not configured.');
        }

        return $baseUrl.'/'.ltrim($path, '/');
    }
}
