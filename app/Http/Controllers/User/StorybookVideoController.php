<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AiApiIntegration;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use App\Services\Audio\FishAudioTextMarkup;
use App\Services\UserActions;
use App\Services\VoiceBillingService;
use App\Services\Media\StoryboardImageNormalizer;
use App\Services\VideoGeneration\H3ComfyVideoService;
use App\Services\VideoGeneration\WorkbenchVideoModelAdapter;
use App\Services\Workflow\YunwuBilling;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

class StorybookVideoController extends Controller
{
    public function planAnimatedStory(Request $request): JsonResponse
    {
        @set_time_limit(240);

        $validated = $request->validate([
            'script' => 'required|string|min:5|max:12000',
            'style_anchor' => 'nullable|string|max:4000',
            'asset_summary' => 'nullable|string|max:12000',
        ]);

        if ($response = $this->nonPositiveBalanceResponse((int) $request->user()->id)) {
            return $response;
        }

        try {
            $plan = $this->generateAnimatedStoryPlan(
                trim((string) $validated['script']),
                trim((string) ($validated['style_anchor'] ?? '')),
                trim((string) ($validated['asset_summary'] ?? ''))
            );
            $plan['billing'] = $this->chargeAnimatedStoryPlan(
                (int) $request->user()->id,
                is_array($plan['billing'] ?? null) ? $plan['billing'] : []
            );

            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => $plan,
            ]);
        } catch (Throwable $e) {
            Log::warning('Animated storybook AI story plan failed', [
                'user_id' => $request->user()?->id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 500,
                'msg' => 'AI 故事计划生成失败：'.$this->formatStoryPlanError($e),
            ], 500);
        }
    }

    public function uploadBgm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bgm' => 'required|file|max:102400',
        ]);

        $file = $request->file('bgm');
        if (!$file || !$file->isValid()) {
            return response()->json(['code' => 422, 'msg' => 'BGM upload failed.'], 422);
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: 'mp3');
        if (!in_array($extension, ['mp3', 'wav', 'm4a', 'aac', 'ogg'], true)) {
            return response()->json(['code' => 422, 'msg' => 'BGM only supports mp3, wav, m4a, aac, ogg.'], 422);
        }

        $dir = public_path('uploads/audios/storybook/'.(int) $request->user()->id);
        File::ensureDirectoryExists($dir);

        $fileName = Carbon::now()->format('Ymd_His').'_'.Str::lower(Str::random(8)).'.'.$extension;
        $file->move($dir, $fileName);

        return response()->json([
            'code' => 200,
            'msg' => 'success',
            'data' => [
                'url' => $request->getSchemeAndHttpHost().'/uploads/audios/storybook/'.(int) $request->user()->id.'/'.$fileName,
                'name' => $file->getClientOriginalName(),
                'size' => File::size($dir.DIRECTORY_SEPARATOR.$fileName),
            ],
        ]);
    }

    public function uploadAnimatedShotVideo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'video' => 'required|file|max:204800',
        ]);

        $file = $request->file('video');
        if (!$file || !$file->isValid()) {
            return response()->json(['code' => 422, 'msg' => '视频上传失败，请重新选择文件。'], 422);
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: 'mp4');
        if (!in_array($extension, ['mp4', 'webm', 'mov', 'm4v'], true)) {
            return response()->json(['code' => 422, 'msg' => '动画视频仅支持 mp4、webm、mov、m4v。'], 422);
        }

        $mime = strtolower((string) $file->getClientMimeType());
        if ($mime !== '' && !str_starts_with($mime, 'video/') && !in_array($mime, ['application/octet-stream'], true)) {
            return response()->json(['code' => 422, 'msg' => '请选择有效的视频文件。'], 422);
        }

        $dir = public_path('uploads/videos/storybook/shot-videos/'.(int) $request->user()->id);
        File::ensureDirectoryExists($dir);

        $fileName = Carbon::now()->format('Ymd_His').'_'.Str::lower(Str::random(8)).'.'.$extension;
        $file->move($dir, $fileName);

        return response()->json([
            'code' => 200,
            'msg' => 'success',
            'data' => [
                'url' => $request->getSchemeAndHttpHost().'/uploads/videos/storybook/shot-videos/'.(int) $request->user()->id.'/'.$fileName,
                'name' => $file->getClientOriginalName(),
                'size' => File::size($dir.DIRECTORY_SEPARATOR.$fileName),
            ],
        ]);
    }

    public function assemble(Request $request): JsonResponse
    {
        @set_time_limit(900);

        $payload = $this->decodePayload($request);
        $shots = $payload['shots'] ?? [];
        if (!is_array($shots) || count($shots) === 0) {
            return response()->json(['code' => 422, 'msg' => 'Please generate and confirm storyboard images first.'], 422);
        }

        if (count($shots) > 80) {
            return response()->json(['code' => 422, 'msg' => 'A single video supports at most 80 shots.'], 422);
        }

        if ((bool) ($payload['use_tts'] ?? true)) {
            if ($response = $this->nonPositiveBalanceResponse((int) $request->user()->id)) {
                return $response;
            }
        }

        $uuid = (string) Str::uuid();
        $workDir = storage_path('app/storybook-videos/'.(int) $request->user()->id.'/'.$uuid);
        $publicDir = public_path('uploads/videos/storybook');
        File::ensureDirectoryExists($workDir);
        File::ensureDirectoryExists($publicDir);

        try {
            $preparedShots = $this->prepareImages($shots, $workDir, (string) ($payload['aspect_ratio'] ?? '16:9'));
            $voiceFiles = [];

            if ((bool) ($payload['use_tts'] ?? true)) {
                $voiceId = trim((string) ($payload['voice_id'] ?? ''));
                if ($voiceId === '') {
                    throw new RuntimeException('TTS is enabled, but voice ID is empty.');
                }
                $voiceFiles = $this->synthesizeShotAudios($preparedShots, $voiceId, $workDir, (int) $request->user()->id);
                $this->applyAudioDurations(
                    $preparedShots,
                    $voiceFiles,
                    (float) ($payload['title_pause'] ?? 1),
                    (float) ($payload['sentence_pause'] ?? 0.5),
                );
            }

            $bgmPath = $this->storeBgm($request, $workDir, (bool) ($payload['bgm_expected'] ?? false));
            $silentVideo = $workDir.DIRECTORY_SEPARATOR.'silent.mp4';
            $subtitles = $workDir.DIRECTORY_SEPARATOR.'subtitles.ass';

            $this->writeConcatFile($preparedShots, $workDir.DIRECTORY_SEPARATOR.'images.ffconcat');
            $this->writeAssSubtitles($preparedShots, $subtitles, (int) ($payload['subtitle_opacity'] ?? 70), $payload);
            $this->renderSilentVideo($workDir, $silentVideo, $subtitles);

            $voiceTrack = '';
            if (count($voiceFiles) > 0) {
                $voiceTrack = $workDir.DIRECTORY_SEPARATOR.'voice_track.wav';
                $this->renderVoiceTrack(
                    $voiceFiles,
                    $voiceTrack,
                    (float) ($payload['title_pause'] ?? 1),
                    (float) ($payload['sentence_pause'] ?? 0.5),
                    $workDir,
                    $preparedShots
                );
            }

            $fileName = 'storybook-'.$uuid.'.mp4';
            $output = $publicDir.DIRECTORY_SEPARATOR.$fileName;
            $this->muxAudio($silentVideo, $output, $voiceTrack, $bgmPath, ((int) ($payload['bgm_volume'] ?? 75)) / 100);

            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => [
                    'url' => $request->getSchemeAndHttpHost().'/uploads/videos/storybook/'.$fileName,
                    'shots' => count($preparedShots),
                    'duration' => round(array_sum(array_column($preparedShots, 'duration')), 1),
                    'used_tts' => count($voiceFiles) > 0,
                    'used_bgm' => $bgmPath !== '',
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json(['code' => 500, 'msg' => $this->formatAssembleError($e)], 500);
        }
    }

    public function submitAnimatedShot(Request $request): JsonResponse
    {
        @set_time_limit(600);

        $validated = $request->validate([
            'model' => 'nullable|string|max:80',
            'model_config' => 'nullable|array',
            'image_url' => 'required|string',
            'prompt' => 'required|string|min:5|max:5000',
            'aspect_ratio' => 'nullable|in:16:9,9:16,1:1',
            'duration' => 'nullable|integer|min:2|max:15',
            'resolution' => 'nullable|in:720p,1080p,720P,1080P',
            'audio' => 'nullable|boolean',
        ], [
            'image_url.required' => 'Please generate and confirm the storyboard image first.',
            'prompt.required' => 'Please fill in the animation prompt first.',
        ]);

        try {
            $model = (string) ($validated['model'] ?? config('ai_gateway.default_video_model', 'pixverse-video'));
            $adapter = app(WorkbenchVideoModelAdapter::class);
            $modelConfig = $this->resolveWorkbenchVideoConfig($validated['model_config'] ?? [], $model);
            $resolution = strtolower((string) ($validated['resolution'] ?? '720p'));
            $videoAspectRatio = (string) ($validated['aspect_ratio'] ?? '16:9');
            $normalizedFirstFrame = 'data:image/png;base64,'.base64_encode(
                app(StoryboardImageNormalizer::class)->normalize(
                    $this->readImageBytes((string) $validated['image_url']),
                    $videoAspectRatio
                )
            );
            $shotCost = $this->animatedShotVideoCost($modelConfig['model'], $resolution);
            $this->assertEnoughAnimatedVideoBalance((int) $request->user()->id, $shotCost);
            $clientBusinessId = 'animated_storybook_'.(int) $request->user()->id.'_'.Str::uuid()->toString();
            if ($modelConfig['provider'] === 'h3_comfy') {
                [$h3Width, $h3Height] = $this->h3ComfyDimensions($videoAspectRatio, $resolution);
                $h3Task = app(H3ComfyVideoService::class)->submitImageToVideo([
                    'first_frame' => $normalizedFirstFrame,
                    'prompt' => trim((string) $validated['prompt']),
                    'width' => $h3Width,
                    'height' => $h3Height,
                    'duration' => (int) ($validated['duration'] ?? 5),
                    'steps' => (int) ($modelConfig['h3_steps'] ?? config('ai_gateway.h3_comfy_steps', 8)),
                    'seed' => random_int(1, 4294967295),
                    'filename_prefix' => 'video/h3_storybook_'.$request->user()->id,
                ]);
                $rawTaskId = trim((string) ($h3Task['raw_task_id'] ?? $h3Task['task_id'] ?? ''));
                if ($rawTaskId === '') {
                    throw new RuntimeException('H3 video task submitted but no task ID was returned.');
                }

                $billing = $this->chargeAnimatedShotVideo((int) $request->user()->id, $shotCost, $modelConfig['model'], $clientBusinessId, [
                    'provider' => $modelConfig['provider'],
                    'duration' => (int) ($validated['duration'] ?? 5),
                    'resolution' => $resolution,
                    'raw_task_id' => $rawTaskId,
                    'width' => $h3Width,
                    'height' => $h3Height,
                ]);

                return response()->json([
                    'code' => 200,
                    'msg' => 'success',
                    'data' => [
                        'task_id' => $this->encodeVideoTaskId('h3_comfy', $rawTaskId),
                        'raw_task_id' => $rawTaskId,
                        'provider' => 'h3_comfy',
                        'client_business_id' => $clientBusinessId,
                        'status' => (string) ($h3Task['status'] ?? 'queued'),
                        'progress' => (int) ($h3Task['progress'] ?? 0),
                        'model' => 'minimax-h3-comfy',
                        'diagnostics' => [
                            'provider' => 'h3_comfy',
                            'model' => 'minimax-h3-comfy',
                            'width' => $h3Width,
                            'height' => $h3Height,
                        ],
                        'billing' => $billing,
                    ],
                ]);
            }
            $submitRequest = $adapter->buildSubmitRequest($modelConfig, [
                'prompt' => trim((string) $validated['prompt']),
                'first_frame_url' => $normalizedFirstFrame,
                'aspect_ratio' => $videoAspectRatio,
                'resolution' => $resolution,
                'duration' => (int) ($validated['duration'] ?? 5),
                'audio' => false,
            ], fn (string $source, string $transport): string => $this->resolveVideoImageInput($source, $transport, $modelConfig['provider'], $modelConfig));
            if ($modelConfig['provider'] === 'apiz' && isset($submitRequest['payload']['params']) && is_array($submitRequest['payload']['params'])) {
                $submitRequest['payload']['params']['client_business_id'] = $clientBusinessId;
            } else {
                $submitRequest['payload']['client_business_id'] = $clientBusinessId;
            }

            Log::info('animated_storybook_video_submit', [
                'provider' => $modelConfig['provider'],
                'model' => $modelConfig['model'],
                'submit_path' => $modelConfig['submit_path'],
                'payload_keys' => array_keys($submitRequest['payload']),
                'payload_audio_exists' => array_key_exists('audio', $submitRequest['payload']) || data_get($submitRequest['payload'], 'params.audio') !== null,
                'payload_audio' => $submitRequest['payload']['audio'] ?? data_get($submitRequest['payload'], 'params.audio'),
                'payload_audio_type' => gettype($submitRequest['payload']['audio'] ?? data_get($submitRequest['payload'], 'params.audio')),
                'client_business_id' => $clientBusinessId,
            ]);

            $response = $this->videoWorkbenchHttp($submitRequest)
                ->post($submitRequest['url'], $submitRequest['payload']);

            if (!$response->successful()) {
                throw new RuntimeException($this->upstreamErrorMessage($response->json(), $response->body(), 'Animation task submit failed'));
            }

            $data = $response->json();
            $taskId = $adapter->extractTaskId($data, $modelConfig);
            $videoUrl = $adapter->extractVideoUrl($data, $modelConfig);
            $billing = $this->chargeAnimatedShotVideo((int) $request->user()->id, $shotCost, $modelConfig['model'], $clientBusinessId, [
                'provider' => $modelConfig['provider'],
                'duration' => (int) ($validated['duration'] ?? 5),
                'resolution' => $resolution,
                'raw_task_id' => trim((string) $taskId),
            ]);
            if ((!is_string($taskId) || trim($taskId) === '') && $videoUrl !== '') {
                return response()->json([
                    'code' => 200,
                    'msg' => 'success',
                    'data' => [
                        'task_id' => '',
                        'raw_task_id' => '',
                        'provider' => $modelConfig['provider'],
                        'client_business_id' => $clientBusinessId,
                        'status' => 'completed',
                        'progress' => 100,
                        'url' => $videoUrl,
                        'video_url' => $videoUrl,
                        'model' => (string) (data_get($data, 'model') ?? $modelConfig['model']),
                        'diagnostics' => $submitRequest['diagnostics'],
                        'billing' => $billing,
                    ],
                ]);
            }

            if (!is_array($data) || !is_string($taskId) || trim($taskId) === '') {
                throw new RuntimeException('Animation task submitted but no task ID was returned. Upstream response: '.$this->responsePreview($data));
            }

            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => [
                    'task_id' => $this->encodeVideoTaskId($modelConfig['provider'], trim($taskId)),
                    'raw_task_id' => trim($taskId),
                    'provider' => $modelConfig['provider'],
                    'client_business_id' => $clientBusinessId,
                    'status' => (string) ($data['status'] ?? 'queued'),
                    'progress' => (int) ($data['progress'] ?? 0),
                    'model' => (string) ($data['model'] ?? $modelConfig['model']),
                    'diagnostics' => $submitRequest['diagnostics'],
                    'billing' => $billing,
                ],
            ]);
        } catch (Throwable $e) {
            Log::warning('Animated storybook video submission failed', [
                'user_id' => (int) optional($request->user())->id,
                'model' => (string) ($modelConfig['model'] ?? $validated['model'] ?? $request->input('model', '')),
                'provider' => (string) ($modelConfig['provider'] ?? ''),
                'resolution' => (string) ($validated['resolution'] ?? $request->input('resolution', '')),
                'duration' => (int) ($validated['duration'] ?? $request->input('duration', 0)),
                'image_url_host' => (string) parse_url((string) ($validated['image_url'] ?? $request->input('image_url', '')), PHP_URL_HOST),
                'image_url_prefix' => mb_substr((string) ($validated['image_url'] ?? $request->input('image_url', '')), 0, 80),
                'prompt_length' => mb_strlen((string) ($validated['prompt'] ?? $request->input('prompt', ''))),
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return response()->json(['code' => 500, 'msg' => $this->formatAnimatedShotError($e)], 500);
        }
    }

    public function animatedShotStatus(string $taskId): JsonResponse
    {
        try {
            [$provider, $rawTaskId] = $this->decodeVideoTaskId($taskId);
            if ($provider === 'h3_comfy') {
                $data = app(H3ComfyVideoService::class)->status($rawTaskId);
                $data['provider'] = $provider;
                $data['raw_task_id'] = $rawTaskId;
                $data['task_id'] = $taskId;

                return response()->json([
                    'code' => 200,
                    'msg' => 'success',
                    'data' => $data,
                ]);
            }

            $response = $provider === 'yunwu'
                ? $this->yunwuHttp()->get($this->yunwuUrl('/video/generations/'.rawurlencode($rawTaskId)))
                : $this->toapisHttp()->get($this->toapisUrl('/videos/generations/'.rawurlencode($rawTaskId)));

            if (!$response->successful()) {
                throw new RuntimeException($this->upstreamErrorMessage($this->responseJson($response), $response->body(), 'Animation task query failed'));
            }

            $data = $this->normalizeVideoTask($this->responseJson($response));
            $data['provider'] = $provider;
            $data['raw_task_id'] = $rawTaskId;
            $data['task_id'] = $taskId;

            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => $data,
            ]);
        } catch (Throwable $e) {
            Log::warning('Animated storybook video status check failed', ['message' => $e->getMessage()]);

            return response()->json(['code' => 500, 'msg' => $this->formatAnimatedShotError($e)], 500);
        }
    }

    public function animatedShotStatusWithConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'task_id' => 'required|string',
            'model' => 'nullable|string|max:80',
            'model_config' => 'nullable|array',
        ]);

        try {
            $model = (string) ($validated['model'] ?? config('ai_gateway.default_video_model', 'pixverse-video'));
            $adapter = app(WorkbenchVideoModelAdapter::class);
            $modelConfig = $this->resolveWorkbenchVideoConfig($validated['model_config'] ?? [], $model);
            if ($modelConfig['provider'] === 'h3_comfy') {
                [$provider, $rawTaskId] = $this->decodeVideoTaskId(trim((string) $validated['task_id']));
                if ($provider !== 'h3_comfy') {
                    $rawTaskId = trim((string) $validated['task_id']);
                }
                $data = app(H3ComfyVideoService::class)->status($rawTaskId);
                $data['provider'] = 'h3_comfy';
                $data['raw_task_id'] = $rawTaskId;
                $data['task_id'] = $this->encodeVideoTaskId('h3_comfy', $rawTaskId);

                return response()->json([
                    'code' => 200,
                    'msg' => 'success',
                    'data' => $data,
                ]);
            }
            $statusRequest = $adapter->buildStatusRequest($modelConfig, trim((string) $validated['task_id']));

            $http = $this->videoWorkbenchHttp($statusRequest);
            $response = strtolower((string) ($statusRequest['method'] ?? 'get')) === 'post'
                ? $http->post($statusRequest['url'], $statusRequest['payload'] ?? [])
                : $http->get($statusRequest['url']);

            if (!$response->successful()) {
                throw new RuntimeException($this->withVideoDiagnostics(
                    $this->upstreamErrorMessage($this->responseJson($response), $response->body(), 'Animation task query failed'),
                    [
                        'provider' => $modelConfig['provider'],
                        'model' => $modelConfig['model'],
                        'query_path' => $modelConfig['query_path'],
                    ]
                ));
            }

            $data = $adapter->normalizeTask($this->responseJson($response), $modelConfig);
            $data['provider'] = $modelConfig['provider'];
            $data['raw_task_id'] = trim((string) $validated['task_id']);

            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => $data,
            ]);
        } catch (Throwable $e) {
            Log::warning('Animated storybook configured video status check failed', ['message' => $e->getMessage()]);

            return response()->json(['code' => 500, 'msg' => $this->formatAnimatedShotError($e)], 500);
        }
    }

    public function assembleAnimated(Request $request): JsonResponse
    {
        @set_time_limit(1200);

        $payload = $this->decodePayload($request);
        $shots = $payload['shots'] ?? [];
        if (!is_array($shots) || count($shots) === 0) {
            return response()->json(['code' => 422, 'msg' => 'Please generate and confirm animated shots first.'], 422);
        }

        $uuid = (string) Str::uuid();
        $workDir = storage_path('app/storybook-videos/'.(int) $request->user()->id.'/'.$uuid);
        $publicDir = public_path('uploads/videos/storybook');
        File::ensureDirectoryExists($workDir);
        File::ensureDirectoryExists($publicDir);

        try {
            $preparedShots = $this->prepareAnimatedShots(
                $shots,
                $workDir,
                (string) ($payload['aspect_ratio'] ?? '16:9'),
                (string) ($payload['video_resolution'] ?? '720p')
            );
            $voiceFiles = [];

            if ((bool) ($payload['use_tts'] ?? true)) {
                $voiceId = trim((string) ($payload['voice_id'] ?? ''));
                if ($voiceId === '') {
                    throw new RuntimeException('TTS is enabled, but voice ID is empty.');
                }
                $voiceFiles = $this->synthesizeShotAudios($preparedShots, $voiceId, $workDir, (int) $request->user()->id);
                $this->applyAudioDurations(
                    $preparedShots,
                    $voiceFiles,
                    (float) ($payload['title_pause'] ?? 1),
                    (float) ($payload['sentence_pause'] ?? 0.5),
                );
            }

            $bgmPath = $this->storeBgm($request, $workDir, (bool) ($payload['bgm_expected'] ?? false));
            $silentVideo = $workDir.DIRECTORY_SEPARATOR.'silent.mp4';
            $subtitles = $workDir.DIRECTORY_SEPARATOR.'subtitles.ass';

            $this->writeAssSubtitles($preparedShots, $subtitles, (int) ($payload['subtitle_opacity'] ?? 70), $payload);
            $this->renderAnimatedVideo($preparedShots, $workDir, $silentVideo, $subtitles);

            $voiceTrack = '';
            if (count($voiceFiles) > 0) {
                $voiceTrack = $workDir.DIRECTORY_SEPARATOR.'voice_track.wav';
                $this->renderVoiceTrack(
                    $voiceFiles,
                    $voiceTrack,
                    (float) ($payload['title_pause'] ?? 1),
                    (float) ($payload['sentence_pause'] ?? 0.5),
                    $workDir,
                    $preparedShots
                );
            }

            $fileName = 'animated-storybook-'.$uuid.'.mp4';
            $output = $publicDir.DIRECTORY_SEPARATOR.$fileName;
            $this->muxAudio($silentVideo, $output, $voiceTrack, $bgmPath, ((int) ($payload['bgm_volume'] ?? 75)) / 100);

            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => [
                    'url' => $request->getSchemeAndHttpHost().'/uploads/videos/storybook/'.$fileName,
                    'shots' => count($preparedShots),
                    'duration' => round(array_sum(array_column($preparedShots, 'duration')), 1),
                    'used_tts' => count($voiceFiles) > 0,
                    'used_bgm' => $bgmPath !== '',
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json(['code' => 500, 'msg' => $this->formatAssembleError($e)], 500);
        }
    }

    public function packageAnimatedAssets(Request $request): JsonResponse
    {
        @set_time_limit(1200);

        $payload = $this->decodePayload($request);
        $shots = $payload['shots'] ?? [];
        if (!is_array($shots) || count($shots) === 0) {
            return response()->json(['code' => 422, 'msg' => 'Please generate and confirm animated shots first.'], 422);
        }

        if (!class_exists(ZipArchive::class)) {
            return response()->json(['code' => 500, 'msg' => 'Server ZipArchive extension is missing.'], 500);
        }

        $uuid = (string) Str::uuid();
        $workDir = storage_path('app/storybook-videos/'.(int) $request->user()->id.'/'.$uuid.'-assets');
        $publicDir = public_path('uploads/videos/storybook/packages');
        File::ensureDirectoryExists($workDir);
        File::ensureDirectoryExists($publicDir);

        try {
            $preparedShots = $this->prepareAnimatedShots(
                $shots,
                $workDir,
                (string) ($payload['aspect_ratio'] ?? '16:9'),
                (string) ($payload['video_resolution'] ?? '720p')
            );
            $voiceFiles = [];

            if ((bool) ($payload['use_tts'] ?? true)) {
                $voiceId = trim((string) ($payload['voice_id'] ?? ''));
                if ($voiceId === '') {
                    throw new RuntimeException('TTS is enabled, but voice ID is empty.');
                }
                $voiceFiles = $this->synthesizeShotAudios($preparedShots, $voiceId, $workDir, (int) $request->user()->id);
                $this->applyAudioDurations(
                    $preparedShots,
                    $voiceFiles,
                    (float) ($payload['title_pause'] ?? 1),
                    (float) ($payload['sentence_pause'] ?? 0.5),
                );
            }

            $bgmPath = $this->storeBgm($request, $workDir, (bool) ($payload['bgm_expected'] ?? false));
            $metadataPath = $workDir.DIRECTORY_SEPARATOR.'metadata.json';
            $srtPath = $workDir.DIRECTORY_SEPARATOR.'subtitles.srt';
            File::put($metadataPath, $this->assetPackageMetadata($preparedShots, $voiceFiles, $payload));
            File::put($srtPath, $this->writeSrtText($preparedShots));

            $fileName = 'animated-storybook-assets-'.$uuid.'.zip';
            $zipPath = $publicDir.DIRECTORY_SEPARATOR.$fileName;
            $this->createAnimatedAssetZip($zipPath, $preparedShots, $voiceFiles, $metadataPath, $srtPath, $bgmPath);

            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => [
                    'url' => $request->getSchemeAndHttpHost().'/uploads/videos/storybook/packages/'.$fileName,
                    'shots' => count($preparedShots),
                    'audios' => count(array_filter($voiceFiles)),
                    'used_tts' => count(array_filter($voiceFiles)) > 0,
                    'used_bgm' => $bgmPath !== '',
                ],
            ]);
        } catch (Throwable $e) {
            Log::warning('Animated storybook asset package failed', ['message' => $e->getMessage()]);

            return response()->json(['code' => 500, 'msg' => '素材包生成失败，请稍后重试。'], 500);
        }
    }

    private function decodePayload(Request $request): array
    {
        $raw = $request->input('payload');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return $request->all();
    }

    private function generateAnimatedStoryPlan(string $script, string $styleAnchor, string $assetSummary): array
    {
        $lines = $this->splitStoryScript($script);
        if (count($lines) === 0) {
            throw new RuntimeException('脚本为空');
        }
        if (count($lines) > 60) {
            throw new RuntimeException('单次最多支持 60 个分镜');
        }

        $batchSize = max(2, (int) config('ai_gateway.storybook_plan_batch_size', 5));
        if (count($lines) <= $batchSize) {
            return $this->generateSingleRequestAnimatedStoryPlan($script, $styleAnchor, $assetSummary);
        }

        return $this->generateBatchedAnimatedStoryPlan($script, $lines, $styleAnchor, $assetSummary, $batchSize);
    }

    private function generateBatchedAnimatedStoryPlan(
        string $script,
        array $lines,
        string $styleAnchor,
        string $assetSummary,
        int $batchSize
    ): array {
        $api = $this->animatedStoryPlanApiConfig();
        $globalSchema = [
            'assets' => [
                'characters' => [[
                    'id' => 'character-id',
                    'name' => '角色名称',
                    'role' => '主角或配角',
                    'visual' => '稳定外貌、服装、年龄或物种特征',
                    'personality' => '性格与表演特征',
                    'notes' => '跨分镜必须保持的约束',
                ]],
                'scenes' => [[
                    'id' => 'scene-id',
                    'name' => '场景名称',
                    'visual' => '空间、光线、关键环境物',
                    'usage' => '出现在哪些镜头',
                ]],
                'props' => [[
                    'id' => 'prop-id',
                    'name' => '道具名称',
                    'visual' => '外观与状态',
                    'usage' => '剧情用途与状态变化',
                ]],
                'costumes' => [[
                    'id' => 'costume-id',
                    'name' => '服装名称',
                    'visual' => '服装外观与颜色',
                    'usage' => '适用角色与一致性规则',
                ]],
            ],
            'publish' => [
                'title' => '中文发布标题',
                'description' => '中文发布简介',
                'tags' => ['中文标签1', '中文标签2'],
            ],
            'story_summary' => '完整故事的因果和结局摘要',
            'continuity_rules' => ['必须跨镜头保持的事实或状态'],
        ];

        $globalMessages = [
            [
                'role' => 'system',
                'content' => implode("\n", [
                    '你是儿童英语动画绘本的总导演。',
                    '先完整理解全部脚本，只规划全局资产、故事因果、连续状态和中文发布素材，不生成分镜。',
                    '只提取脚本中真实出现的角色、重复场景、关键道具和服装，不得沿用旧故事角色或示例资产。',
                    '同一角色、同一地点或同一道具只要重复出现，就建立唯一且稳定的资产。',
                    'continuity_rules 必须记录会延续到后续镜头的关键事实，例如闭眼梦游、物品仍在嘴里、车辆已经离开。',
                    '只输出 JSON，不要 Markdown，不要解释。',
                ]),
            ],
            [
                'role' => 'user',
                'content' => json_encode([
                    'mode' => 'global_plan',
                    'complete_script_lines' => array_values($lines),
                    'style_anchor' => $styleAnchor,
                    'current_assets' => $assetSummary,
                    'required_json_schema' => $globalSchema,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ],
        ];

        $globalResult = $this->requestAnimatedStoryPlanJson(
            $api,
            $globalMessages,
            min(3200, max(1800, 900 + count($lines) * 80))
        );
        $global = $globalResult['decoded'];
        $assets = $this->normalizeAnimatedStoryAssets($global['assets'] ?? null);
        $publish = is_array($global['publish'] ?? null) ? $global['publish'] : [];
        $storySummary = trim((string) ($global['story_summary'] ?? ''));
        $continuityRules = array_values(array_filter(array_map(
            static fn ($rule) => trim((string) $rule),
            is_array($global['continuity_rules'] ?? null) ? $global['continuity_rules'] : []
        )));
        if ($storySummary === '') {
            throw new RuntimeException('AI 返回的全局故事摘要为空');
        }

        $allShots = [];
        $previousFacts = [];
        $billings = [$globalResult['billing']];
        foreach (array_chunk($lines, $batchSize, true) as $chunk) {
            $start = ((int) array_key_first($chunk)) + 1;
            $end = ((int) array_key_last($chunk)) + 1;
            $batchMessages = [
                [
                    'role' => 'system',
                    'content' => implode("\n", [
                        '你是儿童英语动画绘本的分镜导演。请在完整故事和全局资产约束下，只生成 requested_range 指定的镜头。',
                        '根据画面语义和动作边界规划镜头，不受原文换行或句子数量限制。相邻短句若属于同一场景和连续表演可以合并；同一句若包含场景切换或多个无法在单镜完成的动作可以拆分。',
                        '所有 requested_lines 必须按原顺序完整覆盖且只出现一次，english 使用对应原文片段，不得遗漏、改写或重复；其余字段全部使用自然中文。',
                        '每个镜头只引用当前真实可见或直接参与剧情的资产，禁止把全剧资产全部塞入提示词。',
                        '必须延续 previous_shot_facts 和 continuity_rules 中仍然有效的状态，并把关键事实明确写入 story_fact 和 image_prompt。',
                        '不得提前演后续剧情。无关键动作时只做眨眼、呼吸、轻微转头等低风险表演。',
                        'recommended_edit_duration 只能为 3、4、5：轻表演 3 秒，普通单动作 4 秒，连续动作或明显状态变化 5 秒。',
                        'image_prompt 必须能直接生图，明确角色、动作、位置、道具、背景和画风，禁止文字、字幕、logo、水印或乱码。',
                        '每个 scene、emotion、linked_assets、story_fact 不超过 90 个中文字符；image_prompt、animation_beats 不超过 190 个中文字符。',
                        '只输出 JSON，不要 Markdown，不要解释。',
                    ]),
                ],
                [
                    'role' => 'user',
                    'content' => json_encode([
                        'mode' => 'shot_batch',
                        'complete_script_lines' => array_values($lines),
                        'style_anchor' => $styleAnchor,
                        'global_plan' => [
                            'assets' => $assets,
                            'publish' => $publish,
                            'story_summary' => $storySummary,
                            'continuity_rules' => $continuityRules,
                        ],
                        'previous_shot_facts' => $previousFacts,
                        'requested_range' => ['start' => $start, 'end' => $end],
                        'requested_lines' => array_values($chunk),
                        'required_json_schema' => [
                            'shots' => [[
                                'id' => $start,
                                'recommended_edit_duration' => 4,
                                'english' => reset($chunk),
                                'chinese' => '对应中文字幕',
                                'scene' => '本镜头具体画面',
                                'emotion' => '本镜头情绪',
                                'linked_assets' => '仅列本镜头实际使用的资产',
                                'image_prompt' => '完整中文图片生成提示词',
                                'story_fact' => '本镜头事实、前后边界和延续状态',
                                'animation_beats' => '按建议时长拆解动作，剩余时间自然停留',
                            ]],
                        ],
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ],
            ];

            $batchResult = $this->requestAnimatedStoryPlanJson(
                $api,
                $batchMessages,
                min(4200, max(2000, 800 + count($chunk) * 520))
            );
            $batchShots = $batchResult['decoded']['shots'] ?? null;
            if (! is_array($batchShots) || count($batchShots) === 0) {
                throw new RuntimeException("AI 返回的第 {$start}-{$end} 段没有有效分镜");
            }

            foreach (array_values($batchShots) as $offset => $shot) {
                if (! is_array($shot)) {
                    throw new RuntimeException("AI 返回的第 {$start}-{$end} 镜头格式异常");
                }
                $shot['id'] = count($allShots) + 1;
                $allShots[] = $shot;
                $fact = trim((string) ($shot['story_fact'] ?? $shot['storyFact'] ?? ''));
                if ($fact !== '') {
                    $previousFacts[] = $fact;
                }
            }
            $billings[] = $batchResult['billing'];
        }

        $plan = $this->normalizeAnimatedStoryPlan([
            'assets' => $assets,
            'shots' => $allShots,
            'publish' => $publish,
        ], $lines);
        $this->assertPlanMatchesCurrentScript($plan, $script, $assetSummary);
        $plan['billing'] = app(YunwuBilling::class)->combine($billings);
        $plan['billing']['model'] = $api['model'];

        return $plan;
    }

    private function animatedStoryPlanApiConfig(): array
    {
        $integration = AiApiIntegration::defaultFor(AiApiIntegration::CATEGORY_CHAT);
        $model = trim((string) config('ai_gateway.storybook_plan_model', 'gpt-5.6-luna'));
        if ($model === '') {
            $model = trim((string) ($integration?->model ?? config('ai_gateway.default_chat_model', 'gpt-5.5')));
        }

        $api = [
            'base_url' => trim((string) ($integration?->base_url ?? config('ai_gateway.yunwu_base_url', 'https://yunwu.ai/v1'))),
            'api_key' => trim((string) ($integration?->api_key ?? config('ai_gateway.yunwu_api_key', ''))),
            'model' => $model,
            'path' => trim((string) ($integration?->endpoint_path ?? '/chat/completions')),
        ];
        if ($api['base_url'] === '' || $api['api_key'] === '' || $api['model'] === '') {
            throw new RuntimeException('后台默认 Chat 接口未配置完整');
        }

        return $api;
    }

    private function requestAnimatedStoryPlanJson(array $api, array $messages, int $maxTokens): array
    {
        $response = $this->animatedStoryPlanRequest($api['api_key'])
            ->retry(3, 1200, static fn (Throwable $exception): bool => $exception instanceof ConnectionException)
            ->post(rtrim($api['base_url'], '/').'/'.ltrim($api['path'] ?: '/chat/completions', '/'), [
                'model' => $api['model'],
                'messages' => $messages,
                'temperature' => 0.2,
                'max_tokens' => $maxTokens,
                'response_format' => ['type' => 'json_object'],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Chat 接口返回 '.$response->status());
        }

        $content = data_get($response->json(), 'choices.0.message.content');
        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('AI 返回内容为空');
        }
        $decoded = json_decode($content, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('AI 返回不是有效 JSON');
        }
        $usage = data_get($response->json(), 'usage', []);

        return [
            'decoded' => $decoded,
            'billing' => app(YunwuBilling::class)->chat(
                $api['model'],
                is_array($usage) ? $usage : [],
                $response->json()
            ),
        ];
    }

    private function animatedStoryPlanRequest(string $apiKey): PendingRequest
    {
        $request = Http::connectTimeout((int) config('ai_gateway.storybook_plan_connect_timeout', 20))
            ->timeout((int) config('ai_gateway.storybook_plan_timeout', 240))
            ->withToken($apiKey)
            ->withHeaders(['Content-Type' => 'application/json']);

        $proxy = trim((string) config('ai_gateway.proxy', ''));
        if ($proxy !== '') {
            $request = $request->withOptions([
                'proxy' => $proxy,
                'curl' => [CURLOPT_NOPROXY => ''],
            ]);
        }

        return $request;
    }

    private function generateSingleRequestAnimatedStoryPlan(string $script, string $styleAnchor, string $assetSummary): array
    {
        $lines = $this->splitStoryScript($script);
        if (count($lines) === 0) {
            throw new RuntimeException('脚本为空');
        }
        if (count($lines) > 60) {
            throw new RuntimeException('单次最多支持 60 个分镜');
        }

        $integration = AiApiIntegration::defaultFor(AiApiIntegration::CATEGORY_CHAT);
        $baseUrl = trim((string) ($integration?->base_url ?? config('ai_gateway.yunwu_base_url', 'https://yunwu.ai/v1')));
        $apiKey = trim((string) ($integration?->api_key ?? config('ai_gateway.yunwu_api_key', '')));
        $model = trim((string) config('ai_gateway.storybook_plan_model', 'gpt-5.6-luna'));
        if ($model === '') {
            $model = trim((string) ($integration?->model ?? config('ai_gateway.default_chat_model', 'gpt-5.5')));
        }
        $path = trim((string) ($integration?->endpoint_path ?? '/chat/completions'));

        if ($baseUrl === '' || $apiKey === '' || $model === '') {
            throw new RuntimeException('后台默认 Chat 接口未配置完整');
        }

        $schema = [
            'assets' => [
                'characters' => [[
                    'id' => 'character-id',
                    'name' => '角色名称',
                    'role' => '主角或配角',
                    'visual' => '稳定外貌、服装、年龄或物种特征',
                    'personality' => '性格与表演特征',
                    'notes' => '跨分镜必须保持的约束',
                ]],
                'scenes' => [[
                    'id' => 'scene-id',
                    'name' => '场景名称',
                    'visual' => '空间、光线、关键环境物',
                    'usage' => '出现在哪些镜头',
                ]],
                'props' => [[
                    'id' => 'prop-id',
                    'name' => '道具名称',
                    'visual' => '外观与状态',
                    'usage' => '剧情用途与状态变化',
                ]],
                'costumes' => [[
                    'id' => 'costume-id',
                    'name' => '服装名称',
                    'visual' => '服装外观与颜色',
                    'usage' => '适用角色与一致性规则',
                ]],
            ],
            'shots' => [
                [
                    'id' => 1,
                    'recommended_edit_duration' => 4,
                    'english' => $lines[0],
                    'chinese' => '对应中文字幕',
                    'scene' => '本镜头画面描述',
                    'emotion' => '本镜头情绪',
                    'linked_assets' => '本镜头关联角色、场景、道具',
                    'image_prompt' => '完整图片生成提示词',
                    'story_fact' => '本镜头只允许表现的剧情事实，并说明前后镜头边界',
                    'animation_beats' => '0-1秒、1-2秒、2-3.5秒、3.5-5秒动作拆解',
                ],
            ],
            'publish' => [
                'title' => '发布标题',
                'description' => '发布简介',
                'tags' => ['标签1', '标签2'],
            ],
        ];

        $numberedLines = collect($lines)
            ->map(fn (string $line, int $index) => ($index + 1).'. '.$line)
            ->implode("\n");
        $maxTokens = min(7200, max(2400, 900 + count($lines) * 420));

        $messages = [
            [
                'role' => 'system',
                'content' => implode("\n", [
                    '新增字段：每个 shots 项必须包含 recommended_edit_duration，且只能是整数 3、4、5。单句对话、轻表情、单一小动作选 3；普通单动作或短互动选 4；连续动作、明显位移、道具状态变化或同镜头多段信息选 5。该值是建议成片剪辑长度，视频源素材仍会生成 5 秒：3 秒镜头必须在前 3 秒完成动作，4 秒镜头必须在前 4 秒完成动作，余下时间只自然停留，绝不补演后续剧情。',
                    '你是儿童英语动画绘本导演、分镜师和图生视频提示词设计师。',
                    '任务：一次性理解完整脚本，根据画面语义、场景变化、动作复杂度和叙事节奏规划分镜，并填充后续制作流程需要的全部字段。',
                    '硬性规则：',
                    '1. 分镜数量不受输入段落、人工换行或句子数量限制。相邻短句属于同一场景和连续表演时可以合并；一句话包含场景切换或多个无法在单镜完成的动作时可以拆分。',
                    '2. 全部原文必须按顺序完整覆盖且只出现一次；每个 english 保存该镜头对应的原文片段，不得遗漏、改写、调序或重复。',
                    '3. chinese 必须翻译成自然中文，不允许照抄英文。',
                    '4. scene 必须根据当前句子和全故事上下文具体描述画面，不允许使用“亲切互动”“自然互动”等空泛模板。',
                    '4a. 必须先输出 assets 全局资产包：只提取当前脚本实际出现或持续需要的角色、场景、道具、服装。新脚本中没有出现的小狐狸、森林、小鸟等旧资产绝不能输出。角色为小猫、小女孩等新角色时，必须按照脚本事实建立其专属资产卡。',
                    '4b. current_assets 为空时，表示没有任何可沿用资产。严禁根据旧示例、默认故事或常见模板臆造“小狐狸、小鸟、小兔”等角色；只能从 script_lines 中识别角色和物件。',
                    '4c. 一致性资产规则：同一角色、同一地点、同一道具、同一服装只要在 2 个及以上分镜出现，就必须进入 assets 对应分类，并给出稳定 id、清晰视觉描述和出现镜头范围。例如“校车站”多次出现时必须是同一个场景资产；“书包”“校车”“奶酪”等多次出现时必须是同一个道具资产。',
                    '4d. 每个分镜的 linked_assets 必须引用本镜头出现的资产名称，尤其是重复场景和重复道具。后续分镜不得重新发明一个外观不同的同名场景或道具。',
                    '4e. linked_assets 只能列出当前分镜实际可见或直接参与剧情的资产。不要把全剧所有角色、场景、道具都塞进每个镜头；不出现的角色、道具、场景不得出现在该镜头 image_prompt 和 animation_beats 中。',
                    '5. image_prompt 必须可直接用于生图，明确角色、动作、位置、道具、背景、画风；不得在图片里生成文字、字幕、logo、水印或乱码。',
                    '5a. image_prompt、scene、emotion、linked_assets、story_fact、animation_beats 必须全部使用自然中文撰写，便于用户直接审阅和编辑；英文只允许保留在 english 字段。',
                    '6. story_fact 必须明确当前镜头只发生什么、前后剧情边界是什么，不能提前演后续剧情。',
                    '6a. story_fact 必须保留连续状态和关键事实细节，例如梦游/闭着眼睛、嘴里叼着物品、已经离开、仍被遮挡、物品尚未掉落/已经掉落等。只要下一镜仍处于同一状态，就必须继续写明该状态，避免模型把闭眼梦游角色画成清醒睁眼。',
                    '6b. image_prompt 必须显式复述会影响画面判断的关键事实细节，例如“梦游的小鸭子闭着眼睛往前走”“奶酪仍在乌鸦嘴里”“校车已经在远处驶离，不出现新校车”。不要只写笼统动作。',
                    '7. animation_beats 必须按 5 秒拆解动作；没有实质剧情动作时，只做眨眼、点头、呼吸、转头、尾巴/耳朵轻动等原地轻表演。',
                    '8. 图生视频提示必须以角色表演为主，不要只写推进、放大、平移。',
                    '9. 如果故事里有奶酪、唱歌、掉落、拿起、跑走等因果动作，必须严格按脚本顺序，不得提前。',
                    '10. 输出必须紧凑：每个 scene、emotion、linked_assets、story_fact 不超过 90 个中文字符；每个 image_prompt、animation_beats 不超过 190 个中文字符。空间优先留给当前镜头关键事实，不要重复全局资产卡的描述。',
                    '11. 只输出 JSON，不要 Markdown，不要解释。',
                ]),
            ],
            [
                'role' => 'user',
                'content' => json_encode([
                    'script_lines' => $numberedLines,
                    'style_anchor' => $styleAnchor,
                    'current_assets' => $assetSummary,
                    'required_json_schema' => $schema,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ],
        ];

        $response = $this->animatedStoryPlanRequest($apiKey)
            ->retry(2, 1200, static fn (Throwable $exception): bool => $exception instanceof ConnectionException)
            ->post(rtrim($baseUrl, '/').'/'.ltrim($path ?: '/chat/completions', '/'), [
                'model' => $model,
                'messages' => $messages,
                'temperature' => 0.2,
                'max_tokens' => $maxTokens,
                'response_format' => ['type' => 'json_object'],
            ]);

        if (!$response->successful()) {
            throw new RuntimeException('Chat 接口返回 '.$response->status());
        }

        $content = data_get($response->json(), 'choices.0.message.content');
        if (!is_string($content) || trim($content) === '') {
            throw new RuntimeException('AI 返回内容为空');
        }

        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('AI 返回不是有效 JSON');
        }

        $plan = $this->normalizeAnimatedStoryPlan($decoded, $lines);
        $this->assertPlanMatchesCurrentScript($plan, $script, $assetSummary);
        $usage = data_get($response->json(), 'usage', []);
        $plan['billing'] = app(YunwuBilling::class)->chat(
            $model,
            is_array($usage) ? $usage : [],
            $response->json()
        );

        return $plan;
    }

    private function formatStoryPlanError(Throwable $exception): string
    {
        $message = $exception->getMessage();
        $normalized = Str::lower($message);

        if ($exception instanceof ConnectionException || Str::contains($normalized, ['curl error 28', 'curl error 56', 'timed out', 'timeout', 'unexpected eof'])) {
            return 'AI 服务暂时没有响应，系统已自动重试一次仍未成功。请稍后再试；本次不会扣除拆解费用。';
        }

        if (Str::contains($normalized, ['not configured', 'api key', 'configuration'])) {
            return 'AI 服务暂不可用，请联系开发者处理。';
        }

        if (Str::contains($normalized, ['json', '图片提示词', 'assets', '分镜'])) {
            return 'AI 返回的拆解结果不完整，请重新拆解脚本。';
        }

        return 'AI 故事计划暂时生成失败，请稍后重试；本次不会扣除拆解费用。';
    }

    private function formatAnimatedShotError(Throwable $exception): string
    {
        $rawMessage = $exception->getMessage();
        $message = Str::lower($rawMessage);

        if (
            Str::contains($message, ['animation task submit failed', 'animation task query failed'])
            && Str::contains($message, ['quota', 'user quota is not enough', 'not enough', 'insufficient balance', 'balance', '余额不足'])
        ) {
            return 'API余额不足，请联系管理员充值。';
        }

        if (Str::contains($message, ['user quota is not enough', 'quota is not enough', 'api quota', 'upstream quota', 'provider balance', 'balance is not enough'])) {
            return 'API余额不足，请联系管理员充值。';
        }

        if (Str::contains($message, ['insufficient balance', '余额不足'])) {
            return '余额不足，请先充值后再生成动画。';
        }

        if (Str::contains($message, ['first-frame image upload failed', 'first-frame image uploaded', '首帧'])) {
            return '首帧图上传失败，请重新生成或重新确认该分镜图片后再试。';
        }

        if ($exception instanceof ConnectionException || Str::contains($message, ['curl error 28', 'timed out', 'timeout'])) {
            return '动画生成服务响应超时，请稍后重试。本次不会扣除生成费用。';
        }

        if (Str::contains($message, ['not configured', 'api key', 'configuration'])) {
            return '动画服务暂不可用，请联系开发者处理。';
        }

        return '动画任务暂时无法完成，请稍后重试。';
    }

    private function splitStoryScript(string $script): array
    {
        $normalized = preg_replace(
            '/\s+/u',
            ' ',
            str_replace(["\r\n", "\r", "\n"], ' ', trim($script))
        ) ?? trim($script);

        preg_match_all(
            '/[^.!?。！？]+[.!?。！？]+(?:["”’」』】)]+)?|[^.!?。！？]+$/u',
            $normalized,
            $matches
        );

        return collect($matches[0] ?? [])
            ->map(fn ($line) => trim((string) $line))
            ->filter()
            ->values()
            ->all();
    }

    private function assertPlanMatchesCurrentScript(array $plan, string $script, string $assetSummary): void
    {
        if (trim($assetSummary) !== '') {
            return;
        }

        $scriptLower = Str::lower($script);
        $forbidden = [
            ['aliases' => ['小狐狸', 'little fox'], 'script_terms' => ['小狐狸', '狐狸', 'little fox', ' fox']],
            ['aliases' => ['小鸟', 'bird'], 'script_terms' => ['小鸟', '鸟', ' bird']],
            ['aliases' => ['小兔', 'bunny', 'rabbit'], 'script_terms' => ['小兔', '兔子', 'bunny', 'rabbit']],
        ];

        $planText = json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        $planLower = Str::lower($planText);

        foreach ($forbidden as $rule) {
            $appearsInScript = collect($rule['script_terms'])->contains(
                fn (string $term) => Str::contains($scriptLower, Str::lower($term))
            );
            $appearsInPlan = collect($rule['aliases'])->contains(
                fn (string $term) => Str::contains($planLower, Str::lower($term))
            );

            if (!$appearsInScript && $appearsInPlan) {
                throw new RuntimeException('AI 返回了与当前脚本无关的旧角色资产');
            }
        }
    }

    private function normalizeAnimatedStoryPlan(array $decoded, array $lines): array
    {
        $shots = $decoded['shots'] ?? null;
        if (!is_array($shots) || count($shots) === 0) {
            throw new RuntimeException('AI 没有返回有效分镜');
        }

        $normalizedShots = [];
        foreach (array_values($shots) as $index => $shot) {
            if (!is_array($shot)) {
                throw new RuntimeException('AI 返回分镜格式异常');
            }

            $english = trim((string) ($shot['english'] ?? ($lines[$index] ?? '')));
            $chinese = trim((string) ($shot['chinese'] ?? ''));
            $scene = trim((string) ($shot['scene'] ?? ''));
            $emotion = trim((string) ($shot['emotion'] ?? ''));
            $linkedAssets = trim((string) ($shot['linked_assets'] ?? $shot['linkedAssets'] ?? ''));
            $imagePrompt = trim((string) ($shot['image_prompt'] ?? $shot['prompt'] ?? ''));
            $storyFact = trim((string) ($shot['story_fact'] ?? $shot['storyFact'] ?? ''));
            $animationBeats = trim((string) ($shot['animation_beats'] ?? $shot['animationBeats'] ?? ''));
            $recommendedEditDuration = (int) ($shot['recommended_edit_duration'] ?? $shot['recommendedEditDuration'] ?? 4);

            if ($english === '' || $chinese === '' || $scene === '' || $emotion === '' || $imagePrompt === '' || $storyFact === '' || $animationBeats === '' || !in_array($recommendedEditDuration, [3, 4, 5], true)) {
                throw new RuntimeException('AI 返回分镜缺少必要字段');
            }
            if (! $this->containsChinese($imagePrompt)) {
                throw new RuntimeException('AI 返回的图片提示词不是中文，请重新拆解脚本');
            }

            $normalizedShots[] = [
                'id' => $index + 1,
                'kind' => 'story',
                'english' => $english,
                'chinese' => $chinese,
                'scene' => $scene,
                'emotion' => $emotion,
                'linked_assets' => $linkedAssets,
                'image_prompt' => $imagePrompt,
                'story_fact' => $storyFact,
                'animation_beats' => $animationBeats,
                'recommended_edit_duration' => $recommendedEditDuration,
            ];
        }

        $publish = is_array($decoded['publish'] ?? null) ? $decoded['publish'] : [];
        $tags = $publish['tags'] ?? [];
        if (is_string($tags)) {
            $tags = preg_split('/[,，#\s]+/u', $tags) ?: [];
        }

        $title = trim((string) ($publish['title'] ?? ''));
        $description = trim((string) ($publish['description'] ?? ''));
        if (! $this->containsChinese($title) || ! $this->containsChinese($description)) {
            throw new RuntimeException('AI 返回的发布预览不是中文，请重新拆解脚本');
        }

        $plan = [
            'assets' => $this->normalizeAnimatedStoryAssets($decoded['assets'] ?? null),
            'shots' => $normalizedShots,
            'publish' => [
                'title' => $title,
                'description' => $description,
                'tags' => array_values(array_filter(array_map('strval', is_array($tags) ? $tags : []))),
            ],
        ];

        return $this->ensureRepeatedStoryAssets($plan);
    }

    private function ensureRepeatedStoryAssets(array $plan): array
    {
        $plan = $this->ensureRepeatedAssetsOfType(
            $plan,
            'scenes',
            $this->reusableSceneCandidatePatterns(),
            'scene'
        );

        return $this->ensureRepeatedAssetsOfType(
            $plan,
            'props',
            $this->reusablePropCandidatePatterns(),
            'prop'
        );
    }

    private function ensureRepeatedAssetsOfType(array $plan, string $assetType, array $patterns, string $idPrefix): array
    {
        $candidates = [];

        foreach ($plan['shots'] as $shotIndex => $shot) {
            $text = implode('，', array_filter([
                (string) ($shot['linked_assets'] ?? ''),
                (string) ($shot['scene'] ?? ''),
                (string) ($shot['image_prompt'] ?? ''),
                (string) ($shot['story_fact'] ?? ''),
            ]));

            foreach ($patterns as $pattern) {
                if (preg_match_all($pattern, $text, $matches)) {
                    foreach ($matches[0] as $name) {
                        $name = $this->normalizeReusableAssetName($name);
                        if ($name === '') {
                            continue;
                        }

                        $candidates[$name] ??= ['shots' => [], 'contexts' => []];
                        $candidates[$name]['shots'][$shotIndex] = $shotIndex + 1;
                        $candidates[$name]['contexts'][] = trim((string) ($shot['scene'] ?? $shot['image_prompt'] ?? ''));
                    }
                }
            }
        }

        foreach ($candidates as $name => $candidate) {
            $shotNumbers = array_values($candidate['shots']);
            if (count($shotNumbers) < 2 || $this->assetListContainsName($plan['assets'][$assetType] ?? [], $name)) {
                continue;
            }

            $plan['assets'][$assetType][] = [
                'id' => $idPrefix.'-'.(count($plan['assets'][$assetType] ?? []) + 1),
                'name' => $name,
                'visual' => $this->buildReusableAssetVisual($name, $candidate['contexts'] ?? []),
                'usage' => '第'.implode('、', $shotNumbers).'镜头；作为重复出现的固定'.($assetType === 'scenes' ? '场景' : '道具').'保持一致。',
            ];

            foreach ($shotNumbers as $shotNumber) {
                $index = $shotNumber - 1;
                $plan['shots'][$index]['linked_assets'] = $this->appendLinkedAssetName(
                    (string) ($plan['shots'][$index]['linked_assets'] ?? ''),
                    $name
                );
            }
        }

        return $plan;
    }

    private function reusableSceneCandidatePatterns(): array
    {
        return [
            '/[\p{Han}A-Za-z0-9]{0,8}(?:校车站|公交站台|公交站|车站|站台|卧室|教室|学校|操场|森林|小路|草地|花园|树林|树下|树上|农场|田地|果园|瓜田|玉米地|桃树|山坡|河边|湖边|海边|街道|路口|厨房|客厅|餐厅|书店|公园|广场|院子|巴扎)/u',
        ];
    }

    private function reusablePropCandidatePatterns(): array
    {
        return [
            '/(?:蓝色)?(?:书包|校车(?!站)|公交车(?!站)|奶酪|文具|铅笔盒|书本|练习册|玩具箱|小车|篮子|信|玉米|桃子|西瓜|鱼竿|渔网|雨伞|帽子|钥匙|手机|课本|木简)/u',
        ];
    }

    private function normalizeReusableAssetName(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/^(同一个|清晨的|明亮的|温暖的|远处的|路边的|森林里的|儿童绘本|蓝色)/u', '', $name) ?? $name;
        $name = preg_replace('/^(一个|一辆|一只|一本|几本|几支|一些)/u', '', $name) ?? $name;

        return trim($name, " \t\n\r\0\x0B，。、；：:,. ");
    }

    private function assetListContainsName(array $assets, string $name): bool
    {
        $name = Str::lower($name);

        foreach ($assets as $asset) {
            $assetName = Str::lower((string) ($asset['name'] ?? ''));
            $assetId = Str::lower((string) ($asset['id'] ?? ''));
            if ($assetName === $name || Str::contains($assetName, $name) || Str::contains($assetId, $name)) {
                return true;
            }
        }

        return false;
    }

    private function buildReusableAssetVisual(string $name, array $contexts): string
    {
        $context = collect($contexts)
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->first();

        if ($context === null || $context === '') {
            return $name.'作为重复出现的固定资产，保持外观、位置关系、色彩和光线一致。';
        }

        return Str::limit($context, 80, '').'。后续镜头保持'.$name.'的外观、空间结构、色彩和光线一致。';
    }

    private function appendLinkedAssetName(string $linkedAssets, string $name): string
    {
        $items = collect(preg_split('/[、,，;；\s]+/u', $linkedAssets) ?: [])
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->values();

        if (!$items->contains($name)) {
            $items->push($name);
        }

        return $items->implode('、');
    }

    private function normalizeAnimatedStoryAssets(mixed $rawAssets): array
    {
        if (!is_array($rawAssets) || !is_array($rawAssets['characters'] ?? null) || count($rawAssets['characters']) === 0) {
            throw new RuntimeException('AI 返回的风格资产不完整，请重新拆解脚本');
        }

        $normalizeList = function (mixed $items, string $kind, array $fields, bool $required = false): array {
            if (!is_array($items)) {
                if ($required) {
                    throw new RuntimeException('AI 返回的 '.$kind.' 资产不完整，请重新拆解脚本');
                }

                return [];
            }

            $normalized = [];
            foreach (array_values($items) as $index => $item) {
                if (!is_array($item)) {
                    continue;
                }

                $entry = ['id' => trim((string) ($item['id'] ?? ''))];
                foreach ($fields as $field) {
                    $entry[$field] = trim((string) ($item[$field] ?? ''));
                }

                if (in_array('', $entry, true)) {
                    throw new RuntimeException('AI 返回的 '.$kind.' 资产缺少必要字段，请重新拆解脚本');
                }

                $entry['id'] = preg_replace('/[^a-z0-9-]+/i', '-', strtolower($entry['id'])) ?: $kind.'-'.($index + 1);
                $normalized[] = $entry;
            }

            if ($required && count($normalized) === 0) {
                throw new RuntimeException('AI 返回的 '.$kind.' 资产为空，请重新拆解脚本');
            }

            return $normalized;
        };

        return [
            'characters' => $normalizeList($rawAssets['characters'], '角色', ['name', 'role', 'visual', 'personality', 'notes'], true),
            'scenes' => $normalizeList($rawAssets['scenes'] ?? [], '场景', ['name', 'visual', 'usage']),
            'props' => $normalizeList($rawAssets['props'] ?? [], '道具', ['name', 'visual', 'usage']),
            'costumes' => $normalizeList($rawAssets['costumes'] ?? [], '服装', ['name', 'visual', 'usage']),
        ];
    }

    private function containsChinese(string $text): bool
    {
        return preg_match('/\p{Han}/u', $text) === 1;
    }

    private function prepareImages(array $shots, string $workDir, string $aspectRatio = '16:9'): array
    {
        $prepared = [];

        foreach (array_values($shots) as $index => $shot) {
            $imageUrl = trim((string) ($shot['image_url'] ?? $shot['imageUrl'] ?? ''));
            if ($imageUrl === '') {
                throw new RuntimeException('镜头 '.($index + 1).' 缺少已确认图片。');
            }

            $imagePath = $workDir.DIRECTORY_SEPARATOR.sprintf('shot_%03d.png', $index + 1);
            $imageBytes = $this->readImageBytes($imageUrl);
            File::put(
                $imagePath,
                app(StoryboardImageNormalizer::class)->normalize($imageBytes, $aspectRatio)
            );

            $duration = (float) ($shot['duration'] ?? 4);
            $prepared[] = [
                'index' => $index + 1,
                'kind' => trim((string) ($shot['kind'] ?? 'story')),
                'image_path' => $imagePath,
                'english' => trim((string) ($shot['english'] ?? '')),
                'chinese' => trim((string) ($shot['chinese'] ?? '')),
                'emotion' => trim((string) ($shot['emotion'] ?? '')),
                'story_fact' => trim((string) ($shot['story_fact'] ?? $shot['storyFact'] ?? '')),
                'animation_beats' => trim((string) ($shot['animation_beats'] ?? $shot['animationBeats'] ?? '')),
                'duration' => max(1.5, min(12, $duration)),
            ];
        }

        return $prepared;
    }

    private function readImageBytes(string $source): string
    {
        if (str_starts_with($source, 'data:image/')) {
            [$meta, $body] = explode(',', $source, 2) + ['', ''];
            if ($body === '') {
                throw new RuntimeException('Invalid image data format.');
            }
            $decoded = base64_decode($body, true);
            if ($decoded === false) {
                throw new RuntimeException('Image Base64 decode failed.');
            }
            return $decoded;
        }

        if (str_starts_with($source, '/uploads/')) {
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $source), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) {
                return (string) File::get($localPath);
            }
        }

        if (!preg_match('/^https?:\/\//i', $source)) {
            throw new RuntimeException('Image URL must be http(s), /uploads, or data URL.');
        }

        $response = Http::timeout(120)->get($source);
        if (!$response->successful() || $response->body() === '') {
            throw new RuntimeException('Image download failed. Please regenerate or replace the image.');
        }

        return $response->body();
    }

    private function videoProvider(string $model): string
    {
        foreach ((array) config('ai_gateway.model_catalog', []) as $item) {
            if (($item['model'] ?? '') === $model && ($item['type'] ?? '') === 'video') {
                return (string) ($item['provider'] ?? 'yunwu');
            }
        }

        return 'yunwu';
    }

    private function resolveWorkbenchVideoConfig(mixed $input, string $model): array
    {
        $input = is_array($input) ? $input : [];
        $provider = trim((string) ($input['provider'] ?? '')) ?: $this->videoProvider($model);
        $defaults = $this->defaultWorkbenchVideoConfig($provider, $model);

        foreach ($input as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $defaults[$key] = $value;
        }

        return app(WorkbenchVideoModelAdapter::class)->normalizeConfig($defaults, $model);
    }

    private function defaultWorkbenchVideoConfig(string $provider, string $model): array
    {
        $provider = trim($provider) ?: 'yunwu';
        $integration = $this->defaultApiIntegration(AiApiIntegration::CATEGORY_VIDEO);
        $baseUrl = match ($provider) {
            'apiz' => (string) config('ai_gateway.apiz_base_url', 'https://api.apiz.ai'),
            'h3_comfy' => (string) config('services.h3_comfy.base_url', ''),
            'toapis' => (string) config('ai_gateway.toapis_base_url', 'https://toapis.com/v1'),
            default => (string) config('ai_gateway.yunwu_base_url', 'https://yunwu.ai/v1'),
        };
        $apiKey = match ($provider) {
            'apiz' => (string) config('ai_gateway.apiz_api_key', ''),
            'h3_comfy' => (string) config('services.h3_comfy.token', ''),
            'toapis' => (string) config('ai_gateway.toapis_api_key', ''),
            default => (string) config('ai_gateway.yunwu_api_key', ''),
        };

        if ($integration && $integration->provider === $provider) {
            $baseUrl = (string) $integration->base_url;
            $apiKey = (string) ($integration->api_key ?: $apiKey);
        }

        return [
            'provider' => $provider,
            'base_url' => $baseUrl,
            'api_key' => $apiKey,
            'auth_type' => $provider === 'h3_comfy' && $apiKey === '' ? 'none' : 'bearer',
            'model' => $model,
            'submit_path' => match ($provider) {
                'apiz' => '/api/v3/tasks/create',
                'h3_comfy' => '/prompt',
                'toapis' => '/videos/generations',
                default => '/video/generations',
            },
            'query_path' => match ($provider) {
                'apiz' => '/api/v3/tasks/query',
                'h3_comfy' => '/history/{task_id}',
                'toapis' => '/videos/generations/{task_id}',
                default => '/video/generations/{task_id}',
            },
            'image_field' => match ($provider) {
                'yunwu' => 'image,image_urls',
                'apiz' => 'image_url',
                'h3_comfy' => 'image',
                default => 'image_urls',
            },
            'image_transport' => match ($provider) {
                'toapis' => 'upload_to_toapis',
                'h3_comfy' => 'data_url',
                default => 'auto',
            },
            'task_id_path' => match ($provider) {
                'apiz' => 'task_id',
                'toapis' => 'id',
                'h3_comfy' => 'prompt_id',
                default => 'data.id',
            },
            'status_path' => $provider === 'yunwu' ? 'data.status' : 'status',
            'progress_path' => $provider === 'yunwu' ? 'data.progress' : 'progress',
            'video_url_path' => match ($provider) {
                'apiz' => 'result.video_url',
                'toapis' => 'result.data.0.url',
                'h3_comfy' => 'video_url',
                default => 'data.video_url',
            },
            'error_path' => $provider === 'apiz' ? 'error' : 'error.message',
        ];
    }

    private function animatedShotVideoCost(string $model = 'wan2.6-flash', string $resolution = '720p'): float
    {
        if ($model === 'minimax-h3-comfy' || str_contains(strtolower($model), 'h3')) {
            if (strtolower($resolution) === '1080p') {
                return round((float) config('ai_gateway.h3_comfy_shot_cost_1080p', 0.80), 2);
            }

            return round((float) config('ai_gateway.h3_comfy_shot_cost', 0.50), 2);
        }

        if ($model === 'gemini_omni_flash') {
            if (strtolower($resolution) === '1080p') {
                return round((float) config('ai_gateway.storybook_video_gemini_shot_cost_1080p', 1.60), 2);
            }

            return round((float) config('ai_gateway.storybook_video_gemini_shot_cost', 1.00), 2);
        }

        if (strtolower($resolution) === '1080p') {
            return round((float) config('ai_gateway.storybook_video_shot_cost_1080p', 1.40), 2);
        }

        return round((float) config('ai_gateway.storybook_video_shot_cost', 0.80), 2);
    }

    private function h3ComfyDimensions(string $aspectRatio, string $resolution): array
    {
        $high = strtolower($resolution) === '1080p';

        return match ($aspectRatio) {
            '9:16' => $high ? [544, 960] : [416, 736],
            '1:1' => $high ? [768, 768] : [512, 512],
            default => $high ? [960, 544] : [736, 416],
        };
    }

    private function assertEnoughAnimatedVideoBalance(int $userId, float $cost): void
    {
        $wallet = UserWallet::query()->firstOrCreate(['id' => $userId]);
        if (bccomp((string) $wallet->balance, (string) $cost, 4) < 0) {
            throw new RuntimeException("余额不足，请先充值后再生成动画。本镜头预计消耗 {$cost} 元。");
        }
    }

    private function chargeAnimatedShotVideo(int $userId, float $cost, string $model, string $clientBusinessId, array $meta = []): array
    {
        return DB::transaction(function () use ($userId, $cost, $model, $clientBusinessId, $meta) {
            $transaction = (new UserActions())->walletChange(
                point_type: 'balance',
                user_id: $userId,
                type: false,
                price: $cost,
                detail: 'Animated shot video generation',
                order_id: null,
                transaction_type: UserTransaction::TransactionType_AiGateway,
                transaction_data: [
                    'source' => 'animated_storybook_video',
                    'model' => $model,
                    'client_business_id' => $clientBusinessId,
                    ...$meta,
                ],
                transaction_at: Carbon::now()
            );

            $wallet = UserWallet::query()->where('id', $userId)->first();

            return [
                'cost' => $cost,
                'balance' => (float) ($wallet?->balance ?? 0),
                'transaction_id' => (int) $transaction->id,
            ];
        });
    }

    private function insufficientBalanceResponse(int $userId, float $cost): ?JsonResponse
    {
        if ($cost <= 0) {
            return null;
        }

        $wallet = UserWallet::query()->firstOrCreate(['id' => $userId]);
        if (bccomp((string) $wallet->balance, (string) $cost, 4) >= 0) {
            return null;
        }

        return response()->json([
            'code' => 402,
            'msg' => '余额不足，请先充值后再生成绘本。',
            'data' => [
                'required_balance' => round($cost, 4),
                'current_balance' => (float) $wallet->balance,
            ],
        ], 402);
    }

    private function nonPositiveBalanceResponse(int $userId): ?JsonResponse
    {
        $wallet = UserWallet::query()->firstOrCreate(['id' => $userId]);
        if (bccomp((string) $wallet->balance, '0', 4) > 0) {
            return null;
        }

        return response()->json([
            'code' => 402,
            'msg' => '余额不足，请先充值后再生成绘本。',
            'data' => [
                'current_balance' => (float) $wallet->balance,
            ],
        ], 402);
    }

    private function chargeAnimatedStoryPlan(int $userId, array $billing): array
    {
        $amount = round((float) ($billing['billable_cost'] ?? 0), 4);
        if ($amount <= 0) {
            // Some compatible chat providers omit usage and cost fields. Planning is still a paid AI action,
            // so apply the published minimum instead of silently creating an unbilled request.
            $amount = round((float) config('ai_gateway.default_chat_cost', 0.01) * 2, 4);
            $billing['upstream_cost'] = (float) config('ai_gateway.default_chat_cost', 0.01);
            $billing['billing_multiplier'] = 2;
            $billing['billable_cost'] = $amount;
            $billing['source'] = 'minimum_chat_charge';
        }

        return DB::transaction(function () use ($userId, $billing, $amount) {
            $wallet = UserWallet::query()->where('id', $userId)->lockForUpdate()->firstOrFail();

            $wallet->balance = bcsub((string) $wallet->balance, (string) $amount, 4);
            $wallet->total_consumption = bcadd((string) ($wallet->total_consumption ?? 0), (string) $amount, 4);
            $wallet->save();

            $transaction = UserTransaction::query()->create([
                'user_id' => $userId,
                'point_type' => 'balance',
                'type' => false,
                'price' => $amount,
                'detail' => 'Animated storybook AI script planning',
                'order_id' => null,
                'transaction_type' => UserTransaction::TransactionType_AiGateway,
                'transaction_data' => [
                    'source' => 'animated_storybook_plan',
                    'model' => (string) ($billing['model'] ?? ''),
                    'billing_type' => 'chat',
                    'usage' => $billing['usage'] ?? [],
                    'upstream_cost' => (float) ($billing['upstream_cost'] ?? 0),
                    'billing_multiplier' => (float) ($billing['billing_multiplier'] ?? 2),
                    'billed_amount' => $amount,
                ],
                'transaction_at' => Carbon::now(),
            ]);

            return $billing + [
                'transaction_id' => (int) $transaction->id,
                'billed_amount' => $amount,
            ];
        });
    }

    private function resolveVideoImageInput(string $source, string $transport, string $provider, ?array $modelConfig = null): string
    {
        $transport = trim($transport) ?: 'auto';
        if ($transport === 'auto') {
            $transport = match ($provider) {
                'toapis' => 'upload_to_toapis',
                'apiz' => 'upload_to_apiz',
                default => 'data_url',
            };
        }

        return match ($transport) {
            'upload_to_toapis' => $this->uploadImageToToapis($source, $modelConfig),
            'upload_to_apiz' => $this->uploadImageToApiz($source),
            'url', 'public_url' => $source,
            'data_url', 'base64_data' => $this->yunwuVideoImageInput($source),
            default => $source,
        };
    }

    private function videoWorkbenchHttp(array $request): PendingRequest
    {
        $client = Http::connectTimeout(30)
            ->timeout(300)
            ->withHeaders(array_merge(['Content-Type' => 'application/json'], (array) ($request['headers'] ?? [])));

        $authType = (string) ($request['auth_type'] ?? 'bearer');
        $apiKey = trim((string) ($request['api_key'] ?? ''));
        if ($authType === 'bearer' && $apiKey !== '') {
            return $client->withToken($apiKey);
        }
        if ($authType === 'api_key_header' && $apiKey !== '') {
            $header = trim((string) ($request['api_key_header'] ?? 'Authorization')) ?: 'Authorization';

            return $client->withHeaders([$header => $apiKey]);
        }

        return $client;
    }

    private function withVideoDiagnostics(string $message, array $diagnostics): string
    {
        $encoded = json_encode($diagnostics, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $message.($encoded ? ' Request diagnostics: '.$encoded : '');
    }

    private function encodeVideoTaskId(string $provider, string $taskId): string
    {
        $encoded = rtrim(strtr(base64_encode($taskId), '+/', '-_'), '=');

        return $provider.'_'.$encoded;
    }

    private function decodeVideoTaskId(string $taskId): array
    {
        foreach (['h3_comfy', 'yunwu', 'toapis', 'apiz'] as $provider) {
            $prefix = $provider.'_';
            if (!str_starts_with($taskId, $prefix)) {
                continue;
            }

            $encoded = substr($taskId, strlen($prefix));
            $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);

            return [$provider, is_string($decoded) && $decoded !== '' ? $decoded : $encoded];
        }

        return ['toapis', $taskId];
    }

    private function yunwuApiKey(): string
    {
        $integration = $this->defaultApiIntegration(AiApiIntegration::CATEGORY_VIDEO);
        $apiKey = trim((string) ($integration?->api_key ?: config('ai_gateway.yunwu_api_key', '')));
        if ($apiKey === '') {
            throw new RuntimeException('YUNWU_API_KEY is not configured.');
        }

        return $apiKey;
    }

    private function yunwuHttp(): PendingRequest
    {
        return Http::connectTimeout(30)
            ->timeout(300)
            ->withToken($this->yunwuApiKey());
    }

    private function yunwuUrl(string $path): string
    {
        $integration = $this->defaultApiIntegration(AiApiIntegration::CATEGORY_VIDEO);
        $baseUrl = (string) ($integration?->base_url ?: config('ai_gateway.yunwu_base_url', 'https://yunwu.ai/v1'));

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }

    private function yunwuVideoImageInput(string $source): string
    {
        if (str_starts_with($source, 'data:image/')) {
            return $source;
        }

        $host = strtolower((string) parse_url($source, PHP_URL_HOST));
        $isLocalHttp = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
        if (str_starts_with($source, '/uploads/') || $isLocalHttp) {
            return 'data:'.$this->imageMimeType($source).';base64,'.base64_encode($this->readImageBytes($source));
        }

        return $source;
    }

    private function imageMimeType(string $source): string
    {
        if (preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);/', $source, $matches)) {
            return strtolower($matches[1]);
        }

        $path = parse_url($source, PHP_URL_PATH) ?: $source;
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'png' => 'image/png',
            default => 'image/png',
        };
    }

    private function toapisApiKey(?array $modelConfig = null): string
    {
        $integration = $this->defaultApiIntegration(AiApiIntegration::CATEGORY_VIDEO);
        $apiKey = trim((string) ($modelConfig['api_key'] ?? ''))
            ?: trim((string) ($integration?->api_key ?: config('ai_gateway.toapis_api_key', '')));
        if ($apiKey === '') {
            throw new RuntimeException('Video generation API is not configured. Contact developer WeChat colin2534.');
        }

        return $apiKey;
    }

    private function toapisHttp(?array $modelConfig = null): PendingRequest
    {
        return Http::connectTimeout(30)
            ->timeout(300)
            ->withToken($this->toapisApiKey($modelConfig));
    }

    private function toapisUrl(string $path, ?array $modelConfig = null): string
    {
        $integration = $this->defaultApiIntegration(AiApiIntegration::CATEGORY_VIDEO);
        $baseUrl = trim((string) ($modelConfig['base_url'] ?? ''))
            ?: trim((string) ($integration?->base_url ?: config('ai_gateway.toapis_base_url', 'https://toapis.com/v1')));

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }

    private function apizUrl(string $path): string
    {
        return rtrim((string) config('ai_gateway.apiz_base_url', 'https://api.apiz.ai'), '/').'/'.ltrim($path, '/');
    }

    private function uploadImageToToapis(string $source, ?array $modelConfig = null): string
    {
        $response = $this->toapisHttp($modelConfig)
            ->attach('file', $this->readImageBytes($source), $this->imageUploadName($source))
            ->post($this->toapisUrl('/uploads/images', $modelConfig), [
                'purpose' => 'generation',
            ]);

        if (!$response->successful()) {
            throw new RuntimeException($this->upstreamErrorMessage($response->json(), $response->body(), 'First-frame image upload failed'));
        }

        $json = $response->json();
        $url = data_get($json, 'data.url')
            ?: data_get($json, 'url')
            ?: data_get($json, 'data.0.url')
            ?: data_get($json, 'data.file.url');

        if (!is_string($url) || trim($url) === '') {
            throw new RuntimeException('First-frame image uploaded, but upstream returned no usable image URL.');
        }

        return trim($url);
    }

    private function uploadImageToApiz(string $source): string
    {
        $bytes = $this->readImageBytes($source);
        $fileName = $this->imageUploadName($source);
        $contentType = $this->imageMimeType($source);
        $folder = 'storybook-first-frames';
        $accessKey = (string) config('ai_gateway.apiz_storage_access_key', 'sutui_storage_2024');

        $presign = Http::connectTimeout(30)
            ->timeout(120)
            ->post($this->apizUrl('/api/storage/get-upload-url'), [
                'file_name' => $fileName,
                'content_type' => $contentType,
                'folder' => $folder,
                'access_key' => $accessKey,
            ]);

        if (!$presign->successful()) {
            throw new RuntimeException($this->upstreamErrorMessage($presign->json(), $presign->body(), 'APIZ upload presign failed'));
        }

        $json = $presign->json();
        $uploadUrl = data_get($json, 'data.upload_url') ?: data_get($json, 'upload_url');
        $publicUrl = data_get($json, 'data.public_url') ?: data_get($json, 'public_url');
        $fileKey = data_get($json, 'data.file_key') ?: data_get($json, 'file_key');

        if (!is_string($uploadUrl) || trim($uploadUrl) === '' || !is_string($publicUrl) || trim($publicUrl) === '') {
            throw new RuntimeException('APIZ upload presign succeeded, but no upload URL or public URL was returned.');
        }

        $put = Http::connectTimeout(30)
            ->timeout(180)
            ->withBody($bytes, $contentType)
            ->put($uploadUrl);

        if (!$put->successful()) {
            throw new RuntimeException('APIZ first-frame image upload failed: '.mb_substr(trim(strip_tags($put->body())), 0, 300));
        }

        Http::connectTimeout(30)
            ->timeout(60)
            ->post($this->apizUrl('/api/storage/confirm-upload'), [
                'file_key' => $fileKey,
                'file_name' => $fileName,
                'public_url' => $publicUrl,
                'content_type' => $contentType,
                'file_size' => strlen($bytes),
                'folder' => $folder,
                'uploader' => 'gemsbaby-ai-workbench',
                'remark' => 'storybook first frame',
                'access_key' => $accessKey,
            ]);

        return trim($publicUrl);
    }

    private function imageUploadName(string $source): string
    {
        $extension = 'png';
        if (preg_match('/^data:image\/([a-zA-Z0-9.+-]+);/', $source, $matches)) {
            $extension = strtolower($matches[1]);
        } else {
            $path = parse_url($source, PHP_URL_PATH) ?: '';
            $candidate = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (in_array($candidate, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                $extension = $candidate;
            }
        }

        if ($extension === 'jpeg') {
            $extension = 'jpg';
        }

        return 'storybook_first_frame_'.Str::lower(Str::random(10)).'.'.$extension;
    }

    private function upstreamErrorMessage(mixed $json, string $body, string $fallback): string
    {
        $message = data_get($json, 'error.message')
            ?: data_get($json, 'message')
            ?: data_get($json, 'msg')
            ?: data_get($json, 'detail');

        if (is_string($message) && trim($message) !== '') {
            return $fallback.': '.trim($message);
        }

        $body = trim(strip_tags($body));
        if ($body !== '') {
            return $fallback.': '.mb_substr($body, 0, 300);
        }

        return $fallback.'.';
    }

    private function responseJson(Response $response): mixed
    {
        $body = trim($response->body());
        if ($body === '') {
            return null;
        }

        $decoded = json_decode($body, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        $firstJson = $this->firstJsonValue($body);
        if ($firstJson !== '') {
            $decoded = json_decode($firstJson, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                Log::warning('Recovered first JSON value from malformed upstream response', [
                    'status' => $response->status(),
                    'body_length' => strlen($body),
                    'first_json_length' => strlen($firstJson),
                ]);

                return $decoded;
            }
        }

        return null;
    }

    private function firstJsonValue(string $body): string
    {
        $body = trim($body);
        $start = strcspn($body, '{[');
        if ($start >= strlen($body)) {
            return '';
        }

        $open = $body[$start];
        $close = $open === '{' ? '}' : ']';
        $depth = 0;
        $inString = false;
        $escaped = false;
        $length = strlen($body);

        for ($i = $start; $i < $length; $i++) {
            $char = $body[$i];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $inString = false;
                }
                continue;
            }

            if ($char === '"') {
                $inString = true;
                continue;
            }

            if ($char === $open) {
                $depth++;
            } elseif ($char === $close) {
                $depth--;
                if ($depth === 0) {
                    return substr($body, $start, $i - $start + 1);
                }
            }
        }

        return '';
    }

    private function extractVideoTaskId(mixed $data): string
    {
        foreach ([
            'task_id',
            'taskId',
            'id',
            'data.task_id',
            'data.taskId',
            'data.id',
            'data.task.task_id',
            'data.task.taskId',
            'data.task.id',
            'result.task_id',
            'result.taskId',
            'result.id',
            'data.result.task_id',
            'data.result.taskId',
            'data.result.id',
        ] as $path) {
            $value = data_get($data, $path);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
            if (is_int($value) || is_float($value)) {
                return (string) $value;
            }
        }

        return '';
    }

    private function responsePreview(mixed $data): string
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded) || $encoded === '') {
            return 'Unable to encode JSON preview.';
        }

        return mb_substr($encoded, 0, 800);
    }

    private function normalizeVideoTask(mixed $data): array
    {
        $rawStatus = strtolower((string) (
            data_get($data, 'status')
            ?: data_get($data, 'task_status')
            ?: data_get($data, 'state')
            ?: data_get($data, 'data.status')
            ?: data_get($data, 'data.task_status')
            ?: data_get($data, 'data.state')
            ?: 'unknown'
        ));
        $status = match ($rawStatus) {
            'success', 'succeeded', 'complete', 'completed', 'done' => 'completed',
            'failed', 'failure', 'error', 'cancelled', 'canceled' => 'failed',
            'pending', 'queued', 'created', 'waiting' => 'queued',
            'running', 'processing', 'in_progress' => 'processing',
            default => $rawStatus,
        };
        $progress = (int) (data_get($data, 'progress') ?: data_get($data, 'data.progress') ?: 0);
        $url = $this->extractVideoUrl($data);
        $error = data_get($data, 'error.message')
            ?: data_get($data, 'data.error.message')
            ?: data_get($data, 'message')
            ?: data_get($data, 'data.message');

        return [
            'task_id' => (string) (data_get($data, 'id') ?: data_get($data, 'data.id') ?: ''),
            'status' => $status,
            'progress' => max(0, min(100, $progress)),
            'url' => $url,
            'video_url' => $url,
            'error' => is_string($error) ? $error : '',
            'raw_status' => $rawStatus,
        ];
    }

    private function extractVideoUrl(mixed $data): string
    {
        foreach ([
            'result.data.0.url',
            'data.result.data.0.url',
            'data.0.url',
            'result.url',
            'data.url',
            'video_url',
            'data.video_url',
            'output.video_url',
            'data.output.video_url',
            'video.url',
            'data.video.url',
            'videos.0.url',
            'data.videos.0.url',
            'url',
            'output.0.url',
            'data.output.0.url',
        ] as $path) {
            $url = data_get($data, $path);
            if (is_string($url) && trim($url) !== '') {
                return trim($url);
            }
        }

        return '';
    }

    private function prepareAnimatedShots(
        array $shots,
        string $workDir,
        string $aspectRatio = '16:9',
        string $resolution = '720p'
    ): array
    {
        $prepared = $this->prepareImages($shots, $workDir, $aspectRatio);

        foreach ($prepared as $index => &$shot) {
            $videoUrl = trim((string) ($shots[$index]['video_url'] ?? $shots[$index]['videoUrl'] ?? ''));
            if ($videoUrl === '') {
                throw new RuntimeException('镜头 '.($index + 1).' 缺少已确认动画视频。');
            }

            $shot['video_url'] = $videoUrl;
            $shot['video_path'] = $this->downloadVideoSource(
                $videoUrl,
                $workDir,
                $index + 1,
                $aspectRatio,
                $resolution
            );
        }
        unset($shot);

        return $prepared;
    }

    private function downloadVideoSource(
        string $source,
        string $workDir,
        int $index,
        string $aspectRatio = '16:9',
        string $resolution = '720p'
    ): string
    {
        $rawPath = $workDir.DIRECTORY_SEPARATOR.sprintf('shot_video_raw_%03d.mp4', $index);
        $path = $workDir.DIRECTORY_SEPARATOR.sprintf('shot_video_%03d.mp4', $index);
        File::put($rawPath, $this->readVideoBytes($source));

        [$width, $height] = $this->storybookVideoDimensions($aspectRatio, $resolution);
        $filter = "scale={$width}:{$height}:force_original_aspect_ratio=increase,crop={$width}:{$height},fps=30,format=yuv420p";
        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-i', $rawPath,
            '-vf', $filter,
            '-an',
            '-c:v', 'libx264',
            '-preset', 'veryfast',
            '-crf', '20',
            '-pix_fmt', 'yuv420p',
            '-movflags', '+faststart',
            $path,
        ], $workDir);
        File::delete($rawPath);

        return $path;
    }

    private function storybookVideoDimensions(string $aspectRatio, string $resolution): array
    {
        $is1080p = strtolower($resolution) === '1080p';

        return match ($aspectRatio) {
            '9:16' => $is1080p ? [1080, 1920] : [720, 1280],
            '1:1' => $is1080p ? [1080, 1080] : [720, 720],
            default => $is1080p ? [1920, 1080] : [1280, 720],
        };
    }

    private function readVideoBytes(string $source): string
    {
        if (str_starts_with($source, '/uploads/')) {
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $source), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) {
                return (string) File::get($localPath);
            }
        }

        $appUrl = rtrim((string) config('app.url'), '/');
        if ($appUrl !== '' && str_starts_with($source, $appUrl.'/uploads/')) {
            $path = parse_url($source, PHP_URL_PATH) ?: '';
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) {
                return (string) File::get($localPath);
            }
        }

        if (!preg_match('/^https?:\/\//i', $source)) {
            throw new RuntimeException('Animated video URL must be http(s) or /uploads.');
        }

        $urlPath = parse_url($source, PHP_URL_PATH) ?: '';
        if (str_starts_with($urlPath, '/uploads/')) {
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $urlPath), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) {
                return (string) File::get($localPath);
            }
        }

        $response = Http::timeout(300)->get($source);
        if (!$response->successful() || $response->body() === '') {
            throw new RuntimeException('Animated video download failed. Please regenerate this shot.');
        }

        return $response->body();
    }

    private function synthesizeShotAudios(array $shots, string $voiceId, string $workDir, int $userId): array
    {
        if ($this->voiceApiKey() === '') {
            throw new RuntimeException('Voice service is not configured.');
        }

        $files = [];
        $billing = app(VoiceBillingService::class);
        foreach ($shots as $shot) {
            if (($shot['kind'] ?? '') === 'opening') {
                $files[] = '';
                continue;
            }

            $text = app(FishAudioTextMarkup::class)->forStorybookShot($shot);
            if ($text === '') {
                $files[] = '';
                continue;
            }

            $estimate = $billing->estimateTts($text);
            $billing->assertEnoughBalance($userId, (float) $estimate['billed_amount']);

            try {
                $response = $this->voiceHttp()
                    ->withHeaders([
                        'Content-Type' => 'application/json',
                        'model' => $this->voiceModel(),
                    ])
                    ->post($this->voiceUrl((string) config('voice_clone.tts_path', '/v1/tts')), [
                        'text' => $text,
                        'reference_id' => $voiceId,
                        'temperature' => 0.7,
                        'top_p' => 0.7,
                        'prosody' => [
                            'speed' => 1,
                            'volume' => 0,
                            'normalize_loudness' => true,
                        ],
                        'chunk_length' => 300,
                        'normalize' => true,
                        'format' => 'mp3',
                        'sample_rate' => 44100,
                        'mp3_bitrate' => 128,
                        'latency' => 'balanced',
                        'max_new_tokens' => 1024,
                        'repetition_penalty' => 1.2,
                        'min_chunk_length' => 50,
                        'condition_on_previous_chunks' => true,
                        'early_stop_threshold' => 1,
                    ]);
            } catch (ConnectionException $e) {
                throw new RuntimeException('语音生成服务连接失败，请稍后重试。', 0, $e);
            }

            $contentType = (string) $response->header('Content-Type', '');
            if (!$response->successful() || str_contains($contentType, 'application/json') || $response->body() === '') {
                throw new RuntimeException('语音生成服务暂时无法完成，请稍后重试。');
            }

            $path = $workDir.DIRECTORY_SEPARATOR.sprintf('voice_%03d.mp3', (int) $shot['index']);
            File::put($path, $response->body());
            $billing->chargeTts($userId, $text, [
                'voice_id' => $voiceId,
                'model' => $this->voiceModel(),
                'format' => 'mp3',
                'source_context' => 'storybook_video',
                'shot_index' => (int) ($shot['index'] ?? 0),
            ]);
            $files[] = $path;
        }

        return $files;
    }

    private function applyAudioDurations(array &$shots, array $voiceFiles, float $titlePause, float $sentencePause): void
    {
        foreach ($shots as $index => &$shot) {
            if (empty($voiceFiles[$index])) {
                continue;
            }

            $pause = (($shot['kind'] ?? '') === 'opening') ? $titlePause : $sentencePause;
            $shot['duration'] = max(1.5, $this->probeDuration($voiceFiles[$index]) + max(0, $pause));
        }
    }

    private function storeBgm(Request $request, string $workDir, bool $expected = false): string
    {
        $payload = $this->decodePayload($request);

        if (!$request->hasFile('bgm')) {
            $bgmUrl = trim((string) ($payload['bgm_url'] ?? ''));
            if ($bgmUrl !== '') {
                $extension = strtolower(pathinfo(parse_url($bgmUrl, PHP_URL_PATH) ?: 'bgm.mp3', PATHINFO_EXTENSION) ?: 'mp3');
                if (!in_array($extension, ['mp3', 'wav', 'm4a', 'aac', 'ogg'], true)) {
                    $extension = 'mp3';
                }
                $path = $workDir.DIRECTORY_SEPARATOR.'bgm.'.$extension;
                File::put($path, $this->readAudioBytes($bgmUrl));

                return $path;
            }

            if ($expected) {
                throw new RuntimeException('BGM was selected, but no audio file was received. Please select BGM again.');
            }
            return '';
        }

        $file = $request->file('bgm');
        if (!$file || !$file->isValid()) {
            throw new RuntimeException('BGM upload failed.');
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: 'mp3');
        if (!in_array($extension, ['mp3', 'wav', 'm4a', 'aac', 'ogg'], true)) {
            throw new RuntimeException('BGM only supports mp3, wav, m4a, aac, ogg.');
        }

        $path = $workDir.DIRECTORY_SEPARATOR.'bgm.'.$extension;
        File::copy((string) $file->getRealPath(), $path);

        return $path;
    }

    private function readAudioBytes(string $source): string
    {
        if (str_starts_with($source, '/uploads/')) {
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $source), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) {
                return (string) File::get($localPath);
            }
        }

        $appUrl = rtrim((string) config('app.url'), '/');
        if ($appUrl !== '' && str_starts_with($source, $appUrl.'/uploads/')) {
            $path = parse_url($source, PHP_URL_PATH) ?: '';
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) {
                return (string) File::get($localPath);
            }
        }

        if (!preg_match('/^https?:\/\//i', $source)) {
            throw new RuntimeException('BGM URL must be http(s) or /uploads.');
        }

        $urlPath = parse_url($source, PHP_URL_PATH) ?: '';
        if (str_starts_with($urlPath, '/uploads/')) {
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $urlPath), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) {
                return (string) File::get($localPath);
            }
        }

        $response = Http::timeout(120)->get($source);
        if (!$response->successful() || $response->body() === '') {
            throw new RuntimeException('BGM download failed. Please upload it again.');
        }

        return $response->body();
    }

    private function writeConcatFile(array $shots, string $path): void
    {
        $lines = ["ffconcat version 1.0"];
        foreach ($shots as $shot) {
            $lines[] = "file '".$this->ffconcatPath((string) $shot['image_path'])."'";
            $lines[] = 'duration '.number_format((float) $shot['duration'], 3, '.', '');
        }

        $last = end($shots);
        if ($last) {
            $lines[] = "file '".$this->ffconcatPath((string) $last['image_path'])."'";
        }

        File::put($path, implode("\n", $lines)."\n");
    }

    private function writeAssSubtitles(array $shots, string $path, int $transparency, array $options = []): void
    {
        $transparency = max(0, min(95, $transparency));
        $alpha = $this->assAlphaFromTransparency($transparency);
        $titleBgAlpha = $this->assAlphaFromTransparency((int) ($options['opening_title_bg_opacity'] ?? 70));
        $titleSize = max(32, min(96, (int) ($options['opening_title_size'] ?? 64)));
        $titleColor = $this->assColor((string) ($options['opening_title_color'] ?? '#ffffff'));
        $titleAlignment = $this->titleAlignment((string) ($options['opening_title_position'] ?? 'center'));
        $white = '&H00FFFFFF&';
        $black = '&H00000000&';
        $transparentBlack = '&HFF000000&';
        $subtitleBoxColor = '&H'.$alpha.'000000&';
        $titleBackColor = '&H'.$titleBgAlpha.'000000&';
        $header = <<<ASS
[Script Info]
ScriptType: v4.00+
PlayResX: 1280
PlayResY: 720
ScaledBorderAndShadow: yes

[V4+ Styles]
Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding
Style: SubtitleBox,Microsoft YaHei,48,{$transparentBlack},{$transparentBlack},{$subtitleBoxColor},{$subtitleBoxColor},-1,0,0,0,100,100,0,0,3,1,0,2,40,40,96,1
Style: SubtitleText,Microsoft YaHei,48,{$white},{$white},{$black},{$transparentBlack},-1,0,0,0,100,100,0,0,1,2,0,2,40,40,96,1
Style: OpeningTitle,Microsoft YaHei,{$titleSize},{$titleColor},{$white},{$black},{$titleBackColor},-1,0,0,0,100,100,0,0,3,2,0,{$titleAlignment},80,80,120,1

[Events]
Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text
ASS;

        $events = [];
        if ((bool) ($options['opening_title_enabled'] ?? false)) {
            $openingTitle = $this->escapeAssText(trim((string) ($options['opening_title'] ?? '')));
            $openingSubtitle = $this->escapeAssText(trim((string) ($options['opening_title_subtitle'] ?? '')));
            if ($openingTitle !== '') {
                $titleDuration = max(1.2, min(8, (float) ($options['opening_title_duration'] ?? 3)));
                $titleEnd = $this->assTime(min($titleDuration, (float) ($shots[0]['duration'] ?? $titleDuration)));
                $titleText = $openingSubtitle === ''
                    ? $openingTitle
                    : $openingTitle.'\N{\fs'.max(24, (int) round($titleSize * 0.52)).'}'.$openingSubtitle;
                $events[] = "Dialogue: 1,0:00:00.00,{$titleEnd},OpeningTitle,,0,0,0,,{$titleText}";
            }
        }

        $cursor = 0.0;
        foreach ($shots as $shot) {
            $start = $this->assTime($cursor);
            $cursor += (float) $shot['duration'];
            $end = $this->assTime($cursor);
            if (($shot['kind'] ?? '') === 'opening') {
                continue;
            }

            $english = $this->escapeAssText((string) $shot['english']);
            $chinese = $this->escapeAssText((string) $shot['chinese']);
            $text = '{\fs52}'.$english.'\N{\fs36}'.$chinese;
            $events[] = "Dialogue: 0,{$start},{$end},SubtitleBox,,0,0,0,,{$text}";
            $events[] = "Dialogue: 1,{$start},{$end},SubtitleText,,0,0,0,,{$text}";
        }

        File::put($path, $header."\n".implode("\n", $events)."\n");
    }

    private function renderSilentVideo(string $workDir, string $output, string $subtitles): void
    {
        $subtitleFilter = 'subtitles='.basename($subtitles);
        $vf = "scale=1280:720:force_original_aspect_ratio=increase,crop=1280:720,fps=30,{$subtitleFilter},format=yuv420p";

        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-f', 'concat',
            '-safe', '0',
            '-i', $workDir.DIRECTORY_SEPARATOR.'images.ffconcat',
            '-vf', $vf,
            '-pix_fmt', 'yuv420p',
            '-movflags', '+faststart',
            $output,
        ], $workDir);
    }

    private function renderAnimatedVideo(array $shots, string $workDir, string $output, string $subtitles): void
    {
        $clips = [];
        foreach ($shots as $shot) {
            $clips[] = $this->renderAnimatedClip($shot, $workDir);
        }

        $baseVideo = $workDir.DIRECTORY_SEPARATOR.'animated_base.mp4';
        $this->concatAnimatedClips($clips, $workDir, $baseVideo);
        $this->burnSubtitles($baseVideo, $output, $subtitles, $workDir);
    }

    private function renderAnimatedClip(array $shot, string $workDir): string
    {
        $index = (int) ($shot['index'] ?? 0);
        $duration = max(1.5, min(20, (float) ($shot['duration'] ?? 4)));
        $clip = $workDir.DIRECTORY_SEPARATOR.sprintf('animated_clip_%03d.mp4', $index);
        $source = trim((string) ($shot['video_path'] ?? ''));

        if ($source !== '' && File::exists($source)) {
            $this->runProcess([
                $this->ffmpegBinary(),
                '-y',
                '-stream_loop', '-1',
                '-i', $source,
                '-t', number_format($duration, 3, '.', ''),
                '-vf', 'scale=1280:720:force_original_aspect_ratio=increase,crop=1280:720,fps=30,format=yuv420p',
                '-an',
                '-c:v', 'libx264',
                '-preset', 'veryfast',
                '-crf', '20',
                '-pix_fmt', 'yuv420p',
                $clip,
            ], $workDir);

            return $clip;
        }

        $image = trim((string) ($shot['image_path'] ?? ''));
        if ($image === '' || !File::exists($image)) {
            throw new RuntimeException('镜头 '.$index.' 缺少动画视频和兜底图片。');
        }

        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-loop', '1',
            '-t', number_format($duration, 3, '.', ''),
            '-i', $image,
            '-vf', 'scale=1280:720:force_original_aspect_ratio=increase,crop=1280:720,fps=30,format=yuv420p',
            '-an',
            '-c:v', 'libx264',
            '-preset', 'veryfast',
            '-crf', '20',
            '-pix_fmt', 'yuv420p',
            $clip,
        ], $workDir);

        return $clip;
    }

    private function concatAnimatedClips(array $clips, string $workDir, string $output): void
    {
        if (count($clips) === 0) {
            throw new RuntimeException('No animated clips available for concatenation.');
        }

        $listPath = $workDir.DIRECTORY_SEPARATOR.'animated_clips.ffconcat';
        $lines = ["ffconcat version 1.0"];
        foreach ($clips as $clip) {
            $lines[] = "file '".$this->ffconcatPath((string) $clip)."'";
        }
        File::put($listPath, implode("\n", $lines)."\n");

        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-f', 'concat',
            '-safe', '0',
            '-i', $listPath,
            '-c', 'copy',
            '-movflags', '+faststart',
            $output,
        ], $workDir);
    }

    private function createAnimatedAssetZip(string $zipPath, array $shots, array $voiceFiles, string $metadataPath, string $srtPath, string $bgmPath = ''): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create asset package ZIP.');
        }

        try {
            foreach ($shots as $index => $shot) {
                $shotIndex = (int) ($shot['index'] ?? ($index + 1));
                $prefix = sprintf('S%02d_', $shotIndex);

                $imagePath = (string) ($shot['image_path'] ?? '');
                if ($imagePath !== '' && File::exists($imagePath)) {
                    $zip->addFile($imagePath, 'images/'.$prefix.'first_frame.png');
                }

                $videoPath = (string) ($shot['video_path'] ?? '');
                if ($videoPath !== '' && File::exists($videoPath)) {
                    $zip->addFile($videoPath, 'videos/'.$prefix.'animation.mp4');
                }

                $voicePath = (string) ($voiceFiles[$index] ?? '');
                if ($voicePath !== '' && File::exists($voicePath)) {
                    $zip->addFile($voicePath, 'audios/'.$prefix.'voice.mp3');
                }
            }

            if (File::exists($metadataPath)) {
                $zip->addFile($metadataPath, 'metadata.json');
            }
            if (File::exists($srtPath)) {
                $zip->addFile($srtPath, 'subtitles.srt');
            }
            if ($bgmPath !== '' && File::exists($bgmPath)) {
                $zip->addFile($bgmPath, 'bgm/'.basename($bgmPath));
            }
        } finally {
            $zip->close();
        }
    }

    private function assetPackageMetadata(array $shots, array $voiceFiles, array $payload): string
    {
        $items = [];
        foreach ($shots as $index => $shot) {
            $shotIndex = (int) ($shot['index'] ?? ($index + 1));
            $items[] = [
                'index' => $shotIndex,
                'kind' => (string) ($shot['kind'] ?? 'story'),
                'english' => (string) ($shot['english'] ?? ''),
                'chinese' => (string) ($shot['chinese'] ?? ''),
                'duration' => round((float) ($shot['duration'] ?? 0), 3),
                'story_fact' => (string) ($shot['story_fact'] ?? ''),
                'animation_beats' => (string) ($shot['animation_beats'] ?? ''),
                'image_file' => sprintf('images/S%02d_first_frame.png', $shotIndex),
                'video_file' => sprintf('videos/S%02d_animation.mp4', $shotIndex),
                'audio_file' => !empty($voiceFiles[$index]) ? sprintf('audios/S%02d_voice.mp3', $shotIndex) : '',
            ];
        }

        return json_encode([
            'title' => (string) ($payload['title'] ?? ''),
            'created_at' => Carbon::now()->toDateTimeString(),
            'sentence_pause' => (float) ($payload['sentence_pause'] ?? 0.5),
            'use_tts' => count(array_filter($voiceFiles)) > 0,
            'note' => count(array_filter($voiceFiles)) > 0
                ? '素材包已包含逐镜头配音文件，可在剪映中单独微调。'
                : '本次未启用配音，素材包不包含逐镜头音频。',
            'shots' => $items,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    private function writeSrtText(array $shots): string
    {
        $cursor = 0.0;
        $blocks = [];
        foreach ($shots as $index => $shot) {
            $start = $cursor;
            $cursor += (float) ($shot['duration'] ?? 0);
            $english = trim((string) ($shot['english'] ?? ''));
            $chinese = trim((string) ($shot['chinese'] ?? ''));
            $text = trim($english."\n".$chinese);
            if ($text === '') {
                continue;
            }
            $blocks[] = implode("\n", [
                (string) (count($blocks) + 1),
                $this->srtTime($start).' --> '.$this->srtTime($cursor),
                $text,
            ]);
        }

        return implode("\n\n", $blocks)."\n";
    }

    private function srtTime(float $seconds): string
    {
        $milliseconds = (int) round(($seconds - floor($seconds)) * 1000);
        $totalSeconds = (int) floor($seconds);
        $hours = intdiv($totalSeconds, 3600);
        $minutes = intdiv($totalSeconds % 3600, 60);
        $secs = $totalSeconds % 60;

        return sprintf('%02d:%02d:%02d,%03d', $hours, $minutes, $secs, $milliseconds);
    }

    private function burnSubtitles(string $input, string $output, string $subtitles, string $workDir): void
    {
        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-i', $input,
            '-vf', 'subtitles='.basename($subtitles).',format=yuv420p',
            '-an',
            '-c:v', 'libx264',
            '-preset', 'veryfast',
            '-crf', '20',
            '-pix_fmt', 'yuv420p',
            '-movflags', '+faststart',
            $output,
        ], $workDir);
    }

    private function renderVoiceTrack(array $voiceFiles, string $output, float $titlePause, float $sentencePause, string $workDir, array $shots): void
    {
        $listPath = $workDir.DIRECTORY_SEPARATOR.'voice.ffconcat';
        $lines = ["ffconcat version 1.0"];
        foreach ($voiceFiles as $index => $file) {
            if ($file !== '') {
                $segment = $this->normalizeVoiceSegment($file, $workDir, $index);
                $lines[] = "file '".$this->ffconcatPath($segment)."'";
                $pause = (($shots[$index]['kind'] ?? '') === 'opening') ? $titlePause : $sentencePause;
                if ($pause > 0) {
                    $silence = $this->makeSilence($workDir, $index, $pause);
                    $lines[] = "file '".$this->ffconcatPath($silence)."'";
                }
                continue;
            }

            $duration = (float) ($shots[$index]['duration'] ?? 0);
            if ($duration > 0) {
                $silence = $this->makeSilence($workDir, $index, $duration);
                $lines[] = "file '".$this->ffconcatPath($silence)."'";
            }
        }
        File::put($listPath, implode("\n", $lines)."\n");

        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-f', 'concat',
            '-safe', '0',
            '-i', $listPath,
            '-c:a', 'pcm_s16le',
            '-ar', '44100',
            '-ac', '1',
            $output,
        ], $workDir);
    }

    private function normalizeVoiceSegment(string $source, string $workDir, int $index): string
    {
        $path = $workDir.DIRECTORY_SEPARATOR.sprintf('voice_segment_%03d.wav', $index + 1);
        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-i', $source,
            '-vn',
            '-ar', '44100',
            '-ac', '1',
            '-c:a', 'pcm_s16le',
            $path,
        ], $workDir);

        return $path;
    }

    private function makeSilence(string $workDir, int $index, float $duration): string
    {
        $path = $workDir.DIRECTORY_SEPARATOR.sprintf('silence_%03d.wav', $index + 1);
        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-f', 'lavfi',
            '-i', 'anullsrc=r=44100:cl=mono',
            '-t', number_format($duration, 3, '.', ''),
            '-c:a', 'pcm_s16le',
            '-ar', '44100',
            '-ac', '1',
            $path,
        ], $workDir);

        return $path;
    }

    private function muxAudio(string $video, string $output, string $voiceTrack, string $bgmPath, float $bgmVolume): void
    {
        if ($voiceTrack === '' && $bgmPath === '') {
            File::copy($video, $output);
            return;
        }

        if ($voiceTrack !== '' && $bgmPath !== '') {
            $this->runProcess([
                $this->ffmpegBinary(),
                '-y',
                '-i', $video,
                '-i', $voiceTrack,
                '-stream_loop', '-1',
                '-i', $bgmPath,
                '-filter_complex', '[1:a]volume=1.0[a1];[2:a]volume='.number_format($bgmVolume, 2, '.', '').'[a2];[a1][a2]amix=inputs=2:duration=first:dropout_transition=2[a]',
                '-map', '0:v:0',
                '-map', '[a]',
                '-c:v', 'copy',
                '-c:a', 'aac',
                '-b:a', '192k',
                '-shortest',
                '-movflags', '+faststart',
                $output,
            ]);
            return;
        }

        if ($voiceTrack !== '') {
            $this->runProcess([
                $this->ffmpegBinary(),
                '-y',
                '-i', $video,
                '-i', $voiceTrack,
                '-map', '0:v:0',
                '-map', '1:a:0',
                '-c:v', 'copy',
                '-c:a', 'aac',
                '-b:a', '192k',
                '-shortest',
                '-movflags', '+faststart',
                $output,
            ]);
            return;
        }

        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-i', $video,
            '-stream_loop', '-1',
            '-i', $bgmPath,
            '-filter_complex', '[1:a]volume='.number_format($bgmVolume, 2, '.', '').'[a]',
            '-map', '0:v:0',
            '-map', '[a]',
            '-c:v', 'copy',
            '-c:a', 'aac',
            '-b:a', '192k',
            '-shortest',
            '-movflags', '+faststart',
            $output,
        ]);
    }

    private function probeDuration(string $path): float
    {
        $process = new Process([
            $this->ffprobeBinary(),
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $path,
        ]);
        $process->run();

        if (!$process->isSuccessful()) {
            return 3.5;
        }

        return max(0.5, (float) trim($process->getOutput()));
    }

    private function runProcess(array $command, ?string $cwd = null): void
    {
        $process = new Process($command, $cwd);
        $process->setTimeout(900);
        $process->run();

        if (!$process->isSuccessful()) {
            $error = trim($process->getErrorOutput()) ?: trim($process->getOutput()) ?: 'Command returned no error details.';
            throw new RuntimeException('Video assembly failed: '.$this->commandName($command).' execution failed. Details: '.$error);
        }
    }

    private function ffmpegBinary(): string
    {
        return $this->mediaBinary('ffmpeg');
    }

    private function ffprobeBinary(): string
    {
        return $this->mediaBinary('ffprobe');
    }

    private function mediaBinary(string $name): string
    {
        $configured = trim((string) env(strtoupper($name).'_BINARY', ''));
        if ($configured !== '' && is_executable($configured)) {
            return $configured;
        }

        foreach (['/usr/local/bin/'.$name, '/usr/bin/'.$name, '/bin/'.$name] as $candidate) {
            if (is_executable($candidate)) {
                return $candidate;
            }
        }

        return $name;
    }

    private function commandName(array $command): string
    {
        return basename((string) ($command[0] ?? 'command'));
    }

    private function formatAssembleError(Throwable $e): string
    {
        Log::warning('Storybook video assembly failed', ['message' => $e->getMessage()]);

        return '视频组装暂时失败，请检查已确认的素材后稍后重试。';
    }

    private function voiceApiKey(): string
    {
        $integration = $this->defaultApiIntegration(AiApiIntegration::CATEGORY_AUDIO);

        return trim((string) ($integration?->api_key ?: config('voice_clone.api_key', '')));
    }

    private function voiceHttp(): PendingRequest
    {
        $request = Http::connectTimeout((int) config('voice_clone.connect_timeout', 60))
            ->timeout((int) config('voice_clone.timeout', 300))
            ->retry(2, 1200)
            ->withToken($this->voiceApiKey());

        $proxy = trim((string) config('voice_clone.proxy', ''));
        if ($proxy !== '') {
            $request = $request->withOptions(['proxy' => $proxy]);
        }

        return $request;
    }

    private function voiceUrl(string $path): string
    {
        $integration = $this->defaultApiIntegration(AiApiIntegration::CATEGORY_AUDIO);
        $baseUrl = (string) ($integration?->base_url ?: config('voice_clone.base_url', 'https://api.fish.audio'));

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }

    private function voiceModel(): string
    {
        $integration = $this->defaultApiIntegration(AiApiIntegration::CATEGORY_AUDIO);

        return (string) ($integration?->model ?: config('voice_clone.tts_model', 's2-pro'));
    }

    private function defaultApiIntegration(string $category): ?AiApiIntegration
    {
        try {
            return AiApiIntegration::defaultFor($category);
        } catch (Throwable) {
            return null;
        }
    }

    private function ffconcatPath(string $path): string
    {
        return str_replace("'", "'\\''", str_replace('\\', '/', $path));
    }

    private function filterPath(string $path): string
    {
        return str_replace(
            [':', '\\', "'"],
            ['\\:', '/', "\\'"],
            $path
        );
    }

    private function assTime(float $seconds): string
    {
        $hours = (int) floor($seconds / 3600);
        $minutes = (int) floor(($seconds % 3600) / 60);
        $secs = (int) floor($seconds % 60);
        $centis = (int) floor(($seconds - floor($seconds)) * 100);

        return sprintf('%d:%02d:%02d.%02d', $hours, $minutes, $secs, $centis);
    }

    private function assAlphaFromTransparency(int $transparency): string
    {
        $transparency = max(0, min(100, $transparency));

        return strtoupper(str_pad(dechex((int) round(($transparency / 100) * 255)), 2, '0', STR_PAD_LEFT));
    }

    private function assColor(string $hex): string
    {
        $hex = ltrim(trim($hex), '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            $hex = 'ffffff';
        }

        $red = substr($hex, 0, 2);
        $green = substr($hex, 2, 2);
        $blue = substr($hex, 4, 2);

        return '&H00'.$blue.$green.$red.'&';
    }

    private function titleAlignment(string $position): int
    {
        return match ($position) {
            'top' => 8,
            'bottom' => 2,
            default => 5,
        };
    }

    private function escapeAssText(string $text): string
    {
        return str_replace(["\r", "\n", '{', '}'], [' ', ' ', '\{', '\}'], $text);
    }
}
