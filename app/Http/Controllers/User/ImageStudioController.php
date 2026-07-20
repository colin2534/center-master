<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\AiGateway\AiGatewayService;
use App\Services\ApiKeyProvisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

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
                return response()->json([
                    'code' => 502,
                    'msg' => '图片生成服务暂时不可用，请稍后重试。',
                ], 502);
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
                return response()->json([
                    'code' => 500,
                    'msg' => '图片生成结果为空，请重新尝试。',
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

            $status = $e->getMessage() === 'Insufficient account balance.' ? 402 : 500;

            return response()->json([
                'code' => $status,
                'msg' => $status === 402
                    ? '余额不足，充值功能开通中，请联系微信 colin2534 进行人工充值。'
                    : '图片生成服务暂时不可用，请稍后重试。',
            ], $status);
        }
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
