<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\AiGateway\AiGatewayService;
use App\Services\ApiKeyProvisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ImageStudioController extends Controller
{
    public function generate(Request $request, AiGatewayService $gateway, ApiKeyProvisioner $provisioner): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => 'required|string|min:5|max:5000',
            'model' => 'nullable|string|max:80',
            'size' => 'nullable|in:1024x1024,1024x1536,1536x1024,auto',
            'quality' => 'nullable|string|max:50',
            'style' => 'nullable|string|max:50',
            'background' => 'nullable|string|max:50',
            'response_format' => 'nullable|in:url,b64_json',
        ], [
            'prompt.required' => '请输入图片提示词',
            'prompt.min' => '图片提示词至少需要 5 个字',
            'size.in' => '不支持的图片尺寸',
        ]);

        $user = $request->user('web');
        $apiKey = $provisioner->ensureDefaultForUser($user);
        if (!$apiKey->isActive()) {
            return response()->json([
                'code' => 403,
                'msg' => '当前默认 API Key 已禁用，请先到模型中转设置中启用或更换默认 Key。',
            ], 403);
        }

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

        try {
            @set_time_limit(300);
            [$limit, $policy] = $gateway->prepareAccess($apiKey, 'image_generation', $request->input('model'), $request);
            $response = $gateway->forwardImageGeneration($request, $policy);
            $log = $gateway->recordResult($request, $apiKey, $limit, $policy, 'image_generation', '/user/image-studio/generate', $startedAt, $response);

            if (!$response->successful()) {
                $errorMessage = $this->extractImageErrorMessage($response->json(), $response->body());
                $status = $this->imageFailureStatus($response->status(), $errorMessage);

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
                    'msg' => $this->imageFailureMessage($status),
                ], $status);
            }

            $data = $response->json();
            $images = [];
            foreach (($data['data'] ?? []) as $item) {
                if (!empty($item['url'])) {
                    $images[] = [
                        'url' => (string) $item['url'],
                        'revised_prompt' => (string) ($item['revised_prompt'] ?? ''),
                    ];
                    continue;
                }

                if (!empty($item['b64_json'])) {
                    $storedUrl = $this->storeBase64Image((string) $item['b64_json']);
                    if ($storedUrl === null) {
                        continue;
                    }

                    $images[] = [
                        'url' => $storedUrl,
                        'revised_prompt' => (string) ($item['revised_prompt'] ?? ''),
                    ];
                }
            }

            if (count($images) === 0) {
                Log::warning('image_studio_empty_result', [
                    'user_id' => (int) $user->id,
                    'model' => $policy->model,
                    'upstream_model' => $policy->upstream_model,
                    'request_id' => $log->request_id,
                    'response_keys' => is_array($data) ? array_keys($data) : [],
                ]);

                return response()->json([
                    'code' => 500,
                    'msg' => '图片生成完成但没有返回可用图片。请重试本图；如果再次出现，请把镜头编号反馈给开发者。',
                ], 500);
            }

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
                ],
            ]);
        } catch (RuntimeException $e) {
            if ($limit && $policy) {
                $gateway->recordResult($request, $apiKey, $limit, $policy, 'image_generation', '/user/image-studio/generate', $startedAt, null, $e->getMessage());
            }

            $status = $this->runtimeImageFailureStatus($e->getMessage());

            Log::warning('image_studio_runtime_exception', [
                'user_id' => (int) $user->id,
                'model' => $request->input('model'),
                'exception' => $e::class,
                'safe_status' => $status,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => $status,
                'msg' => $this->runtimeImageFailureMessage($e->getMessage(), $status),
            ], $status);
        } catch (Throwable $e) {
            Log::error('image_studio_unexpected_exception', [
                'user_id' => (int) $user->id,
                'model' => $request->input('model'),
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 503,
                'msg' => '图片生成请求连接失败或等待超时。请稍后重试；如果后台已有扣费记录，请先不要连续重复点击，联系开发者核对任务。',
            ], 503);
        }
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
            429 => '图片生成请求过于频繁，请等待一会儿再重试。',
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

        $directory = public_path('uploads/generated-images/'.now()->format('Ymd'));
        File::ensureDirectoryExists($directory);

        $filename = Str::uuid()->toString().'.png';
        file_put_contents($directory.DIRECTORY_SEPARATOR.$filename, $binary);

        return '/uploads/generated-images/'.now()->format('Ymd').'/'.$filename;
    }
}
