<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\ImageGenerationTask;
use App\Models\AiApiIntegration;
use App\Services\Media\CharacterReferenceComposer;
use App\Services\Media\StoryboardImageNormalizer;
use App\Services\AiGateway\AiGatewayService;
use App\Services\ApiKeyProvisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ImageStudioController extends Controller
{
    private function availableImages()
    {
        return AiApiIntegration::where('category', 'image')->where('enabled', true)
            ->where('provider', '!=', 'toapis')->orderByDesc('is_default')->orderBy('id')->get()
            ->filter(fn ($item) => filled($item->model) && filled($item->base_url) && filled($item->api_key))
            ->unique('model')->values();
    }

    public function models(): JsonResponse
    {
        return response()->json(['items' => $this->availableImages()->map(fn ($item) => [
            'model' => $item->model, 'label' => $item->model_label ?: $item->model,
            'is_default' => $item->is_default,
        ])])->header('Cache-Control', 'private, no-store');
    }

    public function generate(Request $request, AiGatewayService $gateway, ApiKeyProvisioner $provisioner, CharacterReferenceComposer $referenceComposer): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => 'required|string|min:5|max:5000',
            'model' => 'nullable|string|max:80',
            'size' => ['nullable', 'string', function ($attribute, $value, $fail) {
                if ($value === 'auto') return;
                if (!preg_match('/^(\d{2,4})x(\d{2,4})$/', $value, $matches)) return $fail('不支持的图片尺寸');
                $width = (int) $matches[1]; $height = (int) $matches[2];
                if ($width % 16 || $height % 16 || min($width, $height) < 1 || max($width, $height) > 3840
                    || max($width, $height) / min($width, $height) > 3 || $width * $height < 655360 || $width * $height > 8294400) {
                    $fail('不支持的图片尺寸');
                }
            }],
            'quality' => 'nullable|string|max:50',
            'style' => 'nullable|string|max:50',
            'background' => 'nullable|string|max:50',
            'response_format' => 'nullable|in:url,b64_json',
            'client_request_id' => 'nullable|uuid',
            'aspect_ratio' => 'nullable|in:16:9,9:16,1:1,3:2,2:3,5:4,4:5,4:3,3:4,21:9,9:21,2:1,1:2',
            'reference_url' => 'nullable|string|max:10000',
            'reference_urls' => 'nullable|array|max:10',
            'reference_urls.*' => 'required|string|max:15000000',
            'reference_mode' => 'nullable|in:separate',
        ], [
            'prompt.required' => '请输入图片提示词',
            'prompt.min' => '图片提示词至少需要 5 个字',
            'size.in' => '不支持的图片尺寸',
        ]);

        $user = $request->user('web');
        $clientRequestId = (string) ($validated['client_request_id'] ?? Str::uuid());
        $existingTask = ImageGenerationTask::query()
            ->where('public_id', $clientRequestId)
            ->where('user_id', (int) $user->id)
            ->first();
        if ($existingTask) {
            return $this->taskResponse($existingTask);
        }

        $studio = in_array($request->input('purpose'), ['avatar_portrait', 'image_studio'], true);
        $selectedModel = false;
        if ($studio || filled($validated['model'] ?? null)) {
            $options = $this->availableImages();
            $requested = trim((string) ($validated['model'] ?? ''));
            $integration = $requested === '' ? $options->firstWhere('is_default', true)
                : $options->firstWhere('model', $requested);
            if ($studio && !$integration) {
                return response()->json(['code' => 422, 'msg' => '图片模型不可用，请刷新页面或检查后台默认接入。',
                    'data' => ['result_status' => 'failed']], 422);
            }
            if ($integration) {
                $validated['model'] = $integration->model;
                $selectedModel = true;
            }
        }

        $task = ImageGenerationTask::query()->create([
            'public_id' => $clientRequestId,
            'user_id' => (int) $user->id,
            'status' => 'processing',
            'model' => (string) ($validated['model'] ?? config('ai_gateway.default_image_model', 'gpt-image-2')),
            'prompt_hash' => hash('sha256', trim((string) $validated['prompt'])),
            'prompt' => trim((string) $validated['prompt']),
        ]);
        ignore_user_abort(true);

        $apiKey = $provisioner->ensureDefaultForUser($user);
        if (!$apiKey->isActive()) {
            $task->update([
                'status' => 'failed',
                'error_message' => '当前图片服务不可用，请联系管理员。',
            ]);
            return response()->json([
                'code' => 403,
                'msg' => '当前默认 API Key 已禁用，请先到模型中转设置中启用或更换默认 Key。',
            ], 403);
        }

        $referenceUrls = collect($validated['reference_urls'] ?? [])
            ->map(fn ($url) => trim((string) $url))
            ->filter()
            ->values()
            ->all();
        $legacyReferenceUrl = trim((string) ($validated['reference_url'] ?? ''));
        if (count($referenceUrls) === 0 && $legacyReferenceUrl !== '') {
            $referenceUrls[] = $legacyReferenceUrl;
        }
        $referencePaths = [];
        $request->replace([
            'prompt' => trim((string) $validated['prompt']),
            'model' => $validated['model'] ?? config('ai_gateway.default_image_model', 'gpt-image-2'),
            'size' => $validated['size'] ?? '1024x1024',
            'quality' => $validated['quality'] ?? '',
            'style' => $validated['style'] ?? '',
            'background' => $validated['background'] ?? '',
            'response_format' => $validated['response_format'] ?? 'url',
        ]);

        $startedAt = microtime(true);
        $limit = null;
        $policy = null;
        $requestType = count($referenceUrls) > 0 ? 'image_edit' : 'image_generation';

        try {
            @set_time_limit(300);
            if (count($referenceUrls) > 0) {
                $referenceBytes = [];
                foreach ($referenceUrls as $referenceUrl) {
                    $referenceBytes[] = $this->readGeneratedImageBytes($referenceUrl);
                }
                $task->update(['reference_images' => array_map(fn ($bytes) => $this->storeImageBytes($bytes), $referenceBytes)]);
                if (($validated['reference_mode'] ?? '') === 'separate') {
                    $files = [];
                    foreach ($referenceBytes as $index => $bytes) {
                        $info = @getimagesizefromstring($bytes);
                        if (! $info) throw new RuntimeException('Invalid reference image.');
                        $path = tempnam(sys_get_temp_dir(), 'storybook-asset-');
                        if (! is_string($path)) throw new RuntimeException('Unable to prepare reference image.');
                        $referencePaths[] = $path;
                        if (file_put_contents($path, $bytes) === false) throw new RuntimeException('Unable to write reference image.');
                        $extension = image_type_to_extension($info[2]);
                        $files[] = new UploadedFile($path, 'reference-'.($index + 1).$extension, $info['mime'], null, true);
                    }
                    $request->files->set('image', $files);
                } else {
                $referencePath = tempnam(sys_get_temp_dir(), 'storybook-character-');
                if (! is_string($referencePath) || file_put_contents($referencePath, $referenceComposer->compose($referenceBytes)) === false) {
                    throw new RuntimeException('Unable to prepare the confirmed character reference image.');
                }
                $referencePaths[] = $referencePath;
                $request->files->set('image', new UploadedFile($referencePath, 'current-shot-character-references.png', 'image/png', null, true));
                }
            }

            [$limit, $policy] = $gateway->prepareAccess($apiKey, $requestType, $request->input('model'), $request, $selectedModel);
            $task->update(['model' => $policy->model]);
            $response = $requestType === 'image_edit'
                ? $gateway->forwardImageEdit($request, $policy, $selectedModel)
                : $gateway->forwardImageGeneration($request, $policy, $selectedModel);
            $log = $gateway->recordResult($request, $apiKey, $limit, $policy, $requestType, '/user/image-studio/generate', $startedAt, $response);

            if (!$response->successful()) {
                $errorMessage = $this->extractImageErrorMessage($response->json(), $response->body());
                $status = $this->imageFailureStatus($response->status(), $errorMessage);
                $failureMessage = $this->imageFailureMessage($status);
                $task->update([
                    'status' => 'failed',
                    'gateway_request_id' => $log->request_id,
                    'error_message' => $failureMessage,
                ]);

                Log::warning('image_studio_generation_failed', [
                    'user_id' => (int) $user->id,
                    'model' => $policy->model,
                    'upstream_model' => $policy->upstream_model,
                    'http_status' => $response->status(),
                    'safe_status' => $status,
                    'message' => $errorMessage,
                    'latency_ms' => (int) ((microtime(true) - $startedAt) * 1000),
                ]);

                return response()->json([
                    'code' => $status,
                    'msg' => $failureMessage,
                    'data' => [
                        'client_request_id' => $clientRequestId,
                        'result_status' => 'failed',
                    ],
                ], $status);
            }

            $data = $response->json();
            $images = [];
            foreach (($data['data'] ?? []) as $item) {
                if (!empty($item['url'])) {
                    $imageUrl = (string) $item['url'];
                    if (str_starts_with($imageUrl, 'data:image/')) {
                        $imageUrl = $this->storeImageBytes($this->readGeneratedImageBytes($imageUrl));
                    }
                    if (($studio || ! $selectedModel) && ! empty($validated['aspect_ratio'])) {
                        try {
                            $imageUrl = $this->storeImageBytes(
                                app(StoryboardImageNormalizer::class)->normalize(
                                    $this->readGeneratedImageBytes($imageUrl),
                                    (string) $validated['aspect_ratio']
                                )
                            );
                        } catch (Throwable $normalizationError) {
                            Log::warning('image_studio_ratio_normalization_failed', [
                                'user_id' => (int) $user->id,
                                'aspect_ratio' => (string) $validated['aspect_ratio'],
                                'message' => $normalizationError->getMessage(),
                            ]);
                        }
                    }

                    $images[] = [
                        'url' => $this->absoluteImageUrl($imageUrl),
                        'path' => $this->localImagePath($imageUrl),
                        'revised_prompt' => (string) ($item['revised_prompt'] ?? ''),
                    ];
                    continue;
                }

                if (!empty($item['b64_json'])) {
                    $binary = base64_decode((string) $item['b64_json'], true);
                    if (is_string($binary) && $binary !== '' && ($studio || ! $selectedModel) && ! empty($validated['aspect_ratio'])) {
                        $binary = app(StoryboardImageNormalizer::class)->normalize(
                            $binary,
                            (string) $validated['aspect_ratio']
                        );
                    }
                    $storedUrl = is_string($binary) && $binary !== ''
                        ? $this->storeImageBytes($binary)
                        : null;
                    if ($storedUrl === null) {
                        continue;
                    }

                    $images[] = [
                        'url' => $this->absoluteImageUrl($storedUrl),
                        'path' => $this->localImagePath($storedUrl),
                        'revised_prompt' => (string) ($item['revised_prompt'] ?? ''),
                    ];
                }
            }

            $images = $this->withoutReferenceImages($images, $task->reference_images ?? []);
            if (count($images) === 0) {
                $task->update([
                    'status' => 'failed',
                    'gateway_request_id' => $log->request_id,
                    'error_message' => '图片生成完成，但没有返回可用图片。',
                ]);

                Log::warning('image_studio_empty_result', [
                    'user_id' => (int) $user->id,
                    'model' => $policy->model,
                    'upstream_model' => $policy->upstream_model,
                    'request_id' => $log->request_id,
                    'response_keys' => is_array($data) ? array_keys($data) : [],
                ]);

                return response()->json([
                    'code' => 500,
                    'msg' => '图片生成完成，但没有返回可用图片。请先点击“刷新结果”，不要立即重新生成。',
                    'data' => [
                        'client_request_id' => $clientRequestId,
                        'result_status' => 'failed',
                    ],
                ], 500);
            }

            $task->update([
                'status' => 'completed',
                'images' => $images,
                'gateway_request_id' => $log->request_id,
                'billed_amount' => (float) $log->billed_amount,
                'error_message' => null,
            ]);

            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => [
                    'images' => $images,
                    'request_id' => $log->request_id,
                    'billed_amount' => (float) $log->billed_amount,
                    'model' => $policy->model,
                    'size' => $request->input('size'),
                    'prompt' => $request->input('prompt'),
                    'reference_images' => $task->reference_images ?? [],
                    'client_request_id' => $clientRequestId,
                    'result_status' => 'completed',
                ],
            ]);
        } catch (RuntimeException $e) {
            if ($limit && $policy) {
                $gateway->recordResult($request, $apiKey, $limit, $policy, $requestType, '/user/image-studio/generate', $startedAt, null, $e->getMessage());
            }

            $status = $this->runtimeImageFailureStatus($e->getMessage());
            $failureMessage = $this->runtimeImageFailureMessage($e->getMessage(), $status);
            $task->update([
                'status' => 'failed',
                'error_message' => $failureMessage,
            ]);

            Log::warning('image_studio_runtime_exception', [
                'user_id' => (int) $user->id,
                'model' => $request->input('model'),
                'exception' => $e::class,
                'safe_status' => $status,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => $status,
                'msg' => $failureMessage,
                'data' => [
                    'client_request_id' => $clientRequestId,
                    'result_status' => 'failed',
                ],
            ], $status);
        } catch (Throwable $e) {
            $cause = $e->getPrevious();
            if ($requestType === 'image_edit' && !isset($response)
                && $cause instanceof \GuzzleHttp\Exception\ConnectException
                && $cause->getRequest()->getMethod() === 'POST'
                && str_ends_with($cause->getRequest()->getUri()->getPath(), '/images/edits')) {
                $context = $cause->getHandlerContext();
                if (in_array($context['errno'] ?? null, [6, 7, 35], true)
                    && ($context['redirect_count'] ?? -1) === 0
                    && ($context['size_upload'] ?? -1) == 0 && ($context['http_code'] ?? -1) === 0) {
                    $message = '图片服务连接失败，生图请求未发出，请稍后重试。';
                    $task->update(['status' => 'failed', 'error_message' => $message]);
                    Log::warning('image_edit_connection_failed', ['id' => $clientRequestId, 'errno' => $context['errno']]);
                    return response()->json(['code' => 503, 'msg' => $message, 'data' => [
                        'client_request_id' => $clientRequestId, 'result_status' => 'failed',
                    ]], 503);
                }
            }
            $task->update([
                'status' => 'uncertain',
                'error_message' => '返回连接中断，上游可能已经生成并计费，但该接口无法反查图片。请先刷新网站保存结果，不要直接重新生成。',
            ]);

            Log::error('image_studio_unexpected_exception', [
                'user_id' => (int) $user->id,
                'model' => $request->input('model'),
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 503,
                'msg' => '图片请求的返回连接中断，上游可能已经生成并计费，但该接口无法反查图片。请先点击“刷新结果”确认网站是否已保存；如果仍无结果，请勿直接重生并联系开发者登记异常。',
                'data' => [
                    'client_request_id' => $clientRequestId,
                    'result_status' => 'uncertain',
                ],
            ], 503);
        } finally {
            foreach ($referencePaths as $referencePath) {
                if (is_string($referencePath) && is_file($referencePath)) {
                    @unlink($referencePath);
                }
            }
        }
    }

    public function result(Request $request, string $requestId): JsonResponse
    {
        $task = ImageGenerationTask::query()
            ->where('public_id', $requestId)
            ->where('user_id', (int) $request->user('web')->id)
            ->first();

        if (! $task) {
            return response()->json([
                'code' => 404,
                'msg' => '没有找到这条图片任务，请联系开发者核对。',
            ], 404);
        }

        return $this->taskResponse($task);
    }

    public function recent(Request $request): JsonResponse
    {
        $start = now()->startOfDay()->subDays(6);
        $base = ImageGenerationTask::query()
            ->where('user_id', $request->user('web')->id)
            ->where('status', 'completed')->where('created_at', '>=', $start);
        $counts = (clone $base)->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')->pluck('total', 'day');
        $days = collect(range(0, 6))->map(fn ($i) => (int) ($counts[$start->copy()->addDays($i)->toDateString()] ?? 0));
        $items = $base->whereNotNull('images')->latest('id')->limit(24)->get()->map(function ($task) {
            $images = $this->normalizeImageItems($task->images ?? []);
            return ['url' => $images[0]['url'] ?? null, 'prompt' => mb_substr($task->prompt ?? '', 0, 100),
                'model' => $task->model, 'createdAt' => $task->created_at->toIso8601String(), 'type' => 'image'];
        })->filter(fn ($item) => !empty($item['url']))->values();
        return response()->json(['days' => $days, 'items' => $items]);
    }

    public function history(Request $request): JsonResponse
    {
        $tasks = ImageGenerationTask::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->where('created_at', '>=', now()->subDays(7))
            ->latest('id')
            ->limit(80)
            ->get();

        return response()->json([
            'code' => 200,
            'msg' => 'success',
            'data' => $tasks->map(function (ImageGenerationTask $task) {
                $normalizedImages = $this->normalizeImageItems($task->images ?? []);
                if ($normalizedImages !== ($task->images ?? [])) {
                    $task->update(['images' => $normalizedImages]);
                }
                $images = $this->withoutReferenceImages($normalizedImages, $task->reference_images ?? []);
                return [
                'client_request_id' => $task->public_id,
                'status' => $task->status,
                'model' => $task->model,
                'prompt' => $task->prompt,
                'reference_images' => $task->reference_images ?? [],
                'images' => $images,
                'request_id' => $task->gateway_request_id,
                'billed_amount' => (float) $task->billed_amount,
                'error_message' => $task->error_message,
                'created_at' => $task->created_at?->toDateTimeString(),
                'updated_at' => $task->updated_at?->toDateTimeString(),
                ];
            })->values(),
        ]);
    }

    private function taskResponse(ImageGenerationTask $task): JsonResponse
    {
        $messages = [
            'processing' => '图片仍在处理中，刷新不会重复生成或扣费。',
            'completed' => '图片结果已恢复。',
            'uncertain' => '返回连接已中断。刷新只能查询网站已保存的结果；该上游接口无法反查图片。如果仍无结果，请不要重新生成，联系开发者登记异常。',
            'failed' => $task->error_message ?: '图片任务失败，未取得可用结果。',
        ];

        return response()->json([
            'code' => 200,
            'msg' => $messages[$task->status] ?? '图片任务状态未知，请联系开发者核对。',
            'data' => [
                'client_request_id' => $task->public_id,
                'status' => $task->status,
                'images' => $this->withoutReferenceImages($this->normalizeImageItems($task->images ?? []), $task->reference_images ?? []),
                'request_id' => $task->gateway_request_id,
                'billed_amount' => (float) $task->billed_amount,
                'updated_at' => $task->updated_at?->toDateTimeString(),
            ],
        ]);
    }

    private function extractImageErrorMessage(mixed $json, string $body): string
    {
        if (is_array($json)) {
            $message = data_get($json, 'error.message')
                ?: data_get($json, 'message')
                ?: data_get($json, 'msg')
                ?: data_get($json, 'error');

            if (is_string($message) && trim($message) !== '') {
                return trim($message);
            }
        }

        return trim(Str::limit($body, 500, ''));
    }

    private function imageFailureStatus(int $httpStatus, string $message): int
    {
        $lower = mb_strtolower($message);

        if ($httpStatus === 402 || str_contains($lower, 'balance') || str_contains($lower, 'quota') || str_contains($lower, '余额') || str_contains($lower, '额度')) {
            return 402;
        }

        if ($httpStatus === 408 || $httpStatus === 504 || str_contains($lower, 'timeout') || str_contains($lower, 'timed out') || str_contains($lower, '超时')) {
            return 504;
        }

        if ($httpStatus === 429 || str_contains($lower, 'rate limit') || str_contains($lower, 'too many')) {
            return 429;
        }

        if ($httpStatus === 400 || str_contains($lower, 'model') || str_contains($lower, 'unsupported')) {
            return 422;
        }

        if ($httpStatus === 401 || $httpStatus === 403 || str_contains($lower, 'auth') || str_contains($lower, 'key')) {
            return 503;
        }

        return 502;
    }

    private function imageFailureMessage(int $status): string
    {
        return match ($status) {
            402 => '图片生成额度不足或账户余额不足，请联系开发者处理后再生成。',
            429 => '当前图片生成通道负载已满，请等待 3-5 分钟后再试；本次请求不会扣费。',
            504 => '图片生成等待超时。可能仍在后台生成，请先不要连续重复点击，稍后刷新或联系开发者核对任务。',
            422 => '当前图片模型或参数不可用，请切换模型后重试，或联系开发者检查模型配置。',
            503 => '图片生成接口配置或授权异常，请联系开发者检查后台配置。',
            default => '图片生成服务返回失败，请稍后重试；如果多次出现，请把镜头编号反馈给开发者。',
        };
    }

    private function runtimeImageFailureStatus(string $message): int
    {
        return $this->imageFailureStatus(500, $message);
    }

    private function runtimeImageFailureMessage(string $message, int $status): string
    {
        if ($message === 'Insufficient account balance.') {
            return '余额不足，请充值后再生成图片。';
        }

        $lower = mb_strtolower($message);
        if (str_contains($lower, 'daily image limit exceeded')) {
            return '今日图片生成次数已达上限，请联系管理员调整额度后再生成。';
        }

        if (str_contains($lower, 'monthly image limit exceeded') || str_contains($lower, 'api key image limit exceeded')) {
            return '图片生成次数已达上限，请联系管理员调整额度后再生成。';
        }

        return $this->imageFailureMessage($status);
    }

    private function storeBase64Image(string $base64): ?string
    {
        $binary = base64_decode($base64, true);
        if ($binary === false || $binary === '') {
            return null;
        }

        return $this->storeImageBytes($binary);
    }

    private function storeImageBytes(string $binary): string
    {
        $directory = public_path('uploads/generated-images/'.now()->format('Ymd'));
        File::ensureDirectoryExists($directory);

        $filename = Str::uuid()->toString().'.png';
        file_put_contents($directory.DIRECTORY_SEPARATOR.$filename, $binary);

        return $this->absoluteImageUrl('/uploads/generated-images/'.now()->format('Ymd').'/'.$filename);
    }

    private function readGeneratedImageBytes(string $source): string
    {
        if (str_starts_with($source, 'data:')) {
            if (! preg_match('#^data:image/(?:png|jpeg|webp);base64,(.+)$#s', $source, $matches)) {
                throw new RuntimeException('Unsupported reference image format. Use PNG, JPEG or WebP.');
            }
            $bytes = base64_decode($matches[1], true);
            if ($bytes === false || ! @getimagesizefromstring($bytes)) throw new RuntimeException('Invalid reference image.');
            return $bytes;
        }
        $sourcePath = $this->localImagePath($source);
        if ($sourcePath !== '') {
            $path = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $sourcePath), DIRECTORY_SEPARATOR));
            if (File::exists($path)) {
                return (string) File::get($path);
            }
        }

        $response = Http::connectTimeout(20)->timeout(120)->get($source);
        if (! $response->successful() || $response->body() === '') {
            throw new RuntimeException('Generated image download failed.');
        }

        return $response->body();
    }

    private function withoutReferenceImages(array $images, array $references): array
    {
        if ($references === [] || $images === []) return $images;

        $hashes = [];
        $referenceBytes = [];
        foreach ($references as $reference) {
            try {
                $bytes = $this->readGeneratedImageBytes((string) $reference);
                $hashes[] = hash('sha256', $bytes);
                $referenceBytes[] = $bytes;
            } catch (Throwable) {
                // Keep results when the reference cannot be verified.
            }
        }
        if ($hashes === []) return $images;

        return array_values(array_filter($images, function ($image) use ($hashes, $referenceBytes) {
            try {
                $url = (string) ($image['url'] ?? '');
                if ($this->localImagePath($url) !== '' || str_starts_with($url, 'data:')) {
                    $bytes = $this->readGeneratedImageBytes($url);
                } else {
                    $response = Http::connectTimeout(2)->timeout(4)->get($url);
                    if (! $response->successful() || $response->body() === '') return true;
                    $bytes = $response->body();
                }
                if (in_array(hash('sha256', $bytes), $hashes, true)) return false;
                foreach ($referenceBytes as $reference) {
                    if ($this->sameReferenceImage($reference, $bytes)) return false;
                }
                return true;
            } catch (Throwable) {
                return true;
            }
        }));
    }

    private function sameReferenceImage(string $reference, string $candidate): bool
    {
        if (! function_exists('imagecreatefromstring')) return false;
        $a = @imagecreatefromstring($reference);
        $b = @imagecreatefromstring($candidate);
        if (! $a || ! $b) return false;
        $smallA = imagecreatetruecolor(64, 64);
        $smallB = imagecreatetruecolor(64, 64);
        imagecopyresampled($smallA, $a, 0, 0, 0, 0, 64, 64, imagesx($a), imagesy($a));
        imagecopyresampled($smallB, $b, 0, 0, 0, 0, 64, 64, imagesx($b), imagesy($b));
        $difference = 0;
        for ($x = 0; $x < 64; $x++) {
            for ($y = 0; $y < 64; $y++) {
                $p = imagecolorat($smallA, $x, $y);
                $q = imagecolorat($smallB, $x, $y);
                $difference += abs((($p >> 16) & 255) - (($q >> 16) & 255))
                    + abs((($p >> 8) & 255) - (($q >> 8) & 255)) + abs(($p & 255) - ($q & 255));
            }
        }
        return $difference / (64 * 64 * 3) <= 3;
    }

    private function normalizeImageItems(array $images): array
    {
        return collect($images)
            ->filter(fn ($item) => is_array($item))
            ->map(function (array $item) {
                $url = (string) ($item['url'] ?? '');
                $dataOffset = strpos($url, 'data:image/');
                if ($dataOffset !== false) {
                    $url = $this->storeImageBytes($this->readGeneratedImageBytes(substr($url, $dataOffset)));
                    $item['path'] = $this->localImagePath($url);
                }
                $path = (string) ($item['path'] ?? $this->localImagePath($url));
                if ($url !== '') {
                    $item['url'] = $this->absoluteImageUrl($url);
                }
                if ($path !== '') {
                    $item['path'] = $path;
                }

                return $item;
            })
            ->values()
            ->all();
    }

    private function absoluteImageUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || preg_match('#^https?://#i', $url)) {
            return $url;
        }

        return rtrim(request()->getSchemeAndHttpHost(), '/').'/'.ltrim($url, '/');
    }

    private function localImagePath(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : $url;

        return str_starts_with($path, '/uploads/') ? $path : '';
    }
}
