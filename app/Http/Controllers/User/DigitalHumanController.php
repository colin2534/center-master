<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\DigitalHuman\HeyGenDigitalHumanService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class DigitalHumanController extends Controller
{
    public function config(HeyGenDigitalHumanService $service)
    {
        $account = null;
        if ($service->configured()) {
            try {
                $account = $service->me()['data'] ?? null;
            } catch (RuntimeException $e) {
                $account = ['error' => $e->getMessage()];
            }
        }

        return response()->json([
            'code' => 200,
            'msg' => 'success',
            'data' => [
                'configured' => $service->configured(),
                'account' => $this->publicAccountInfo(is_array($account) ? $account : null),
                'defaults' => [
                    'resolution' => '1080p',
                    'aspect_ratio' => '16:9',
                    'engine' => 'avatar_iv',
                    'caption' => true,
                    'output_format' => 'mp4',
                ],
                'pricing_note' => '验证阶段按接口实际消耗为准，暂不对外自动开放。',
            ],
        ]);
    }

    public function avatars(HeyGenDigitalHumanService $service)
    {
        try {
            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => ['avatars' => $service->avatars()],
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['code' => 500, 'msg' => $e->getMessage()], 500);
        }
    }

    public function voices(HeyGenDigitalHumanService $service)
    {
        try {
            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => ['voices' => $service->voices()],
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['code' => 500, 'msg' => $e->getMessage()], 500);
        }
    }

    public function create(Request $request, HeyGenDigitalHumanService $service)
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:120',
            'avatar_id' => 'required|string|max:180',
            'voice_id' => 'nullable|string|max:180',
            'script' => 'required|string|min:1|max:8000',
            'audio_url' => 'nullable|url|max:1000',
            'resolution' => 'nullable|in:720p,1080p',
            'aspect_ratio' => 'nullable|in:16:9,9:16,1:1',
            'engine' => 'nullable|in:avatar_iii,avatar_iv,avatar_v',
            'caption' => 'nullable|boolean',
            'motion_prompt' => 'nullable|string|max:1000',
        ]);

        if (empty($validated['voice_id']) && empty($validated['audio_url'])) {
            return response()->json([
                'code' => 422,
                'msg' => '请填写音色 ID，或提供一段可访问的音频链接。',
            ], 422);
        }

        $payload = [
            'type' => 'avatar',
            'avatar_id' => trim((string) $validated['avatar_id']),
            'title' => trim((string) ($validated['title'] ?? '数字人口播验证')),
            'resolution' => (string) ($validated['resolution'] ?? '1080p'),
            'aspect_ratio' => (string) ($validated['aspect_ratio'] ?? '16:9'),
            'output_format' => 'mp4',
            'engine' => ['type' => (string) ($validated['engine'] ?? 'avatar_iv')],
        ];

        if ((bool) ($validated['caption'] ?? true)) {
            $payload['caption'] = ['file_format' => 'srt', 'style' => 'default'];
        }

        if (!empty($validated['audio_url'])) {
            $payload['audio_url'] = trim((string) $validated['audio_url']);
        } else {
            $payload['script'] = trim((string) $validated['script']);
            $payload['voice_id'] = trim((string) $validated['voice_id']);
        }

        if (($validated['engine'] ?? 'avatar_iv') === 'avatar_v' && !empty($validated['motion_prompt'])) {
            $payload['motion_prompt'] = trim((string) $validated['motion_prompt']);
        }

        try {
            $result = $service->createVideo($payload);
            $videoId = (string) (Arr::get($result, 'data.video_id') ?? Arr::get($result, 'video_id') ?? Arr::get($result, 'id') ?? '');

            Log::info('digital_human_video_submitted', [
                'user_id' => $request->user()->id,
                'video_id' => $videoId ?: null,
                'engine' => $payload['engine'],
                'aspect_ratio' => $validated['aspect_ratio'] ?? '16:9',
            ]);

            return response()->json([
                'code' => 200,
                'msg' => '数字人任务已提交',
                'data' => [
                    'video_id' => $videoId,
                    'raw' => $this->compactResult($result),
                ],
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['code' => 500, 'msg' => $e->getMessage()], 500);
        } catch (Throwable $e) {
            Log::error('digital_human_video_unexpected_failed', [
                'user_id' => $request->user()->id,
                'message' => $e->getMessage(),
            ]);
            return response()->json(['code' => 500, 'msg' => '数字人任务提交失败，请稍后重试。'], 500);
        }
    }

    public function status(string $videoId, HeyGenDigitalHumanService $service)
    {
        try {
            $result = $service->video($videoId);
            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => $this->compactResult($result),
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['code' => 500, 'msg' => $e->getMessage()], 500);
        }
    }

    private function compactResult(array $result): array
    {
        $data = Arr::get($result, 'data', $result);

        return [
            'id' => Arr::get($data, 'id') ?? Arr::get($data, 'video_id'),
            'video_id' => Arr::get($data, 'video_id') ?? Arr::get($data, 'id'),
            'status' => Arr::get($data, 'status') ?? Arr::get($data, 'state'),
            'video_url' => Arr::get($data, 'video_url') ?? Arr::get($data, 'url'),
            'thumbnail_url' => Arr::get($data, 'thumbnail_url'),
            'duration' => Arr::get($data, 'duration'),
            'created_at' => Arr::get($data, 'created_at'),
            'updated_at' => Arr::get($data, 'updated_at'),
        ];
    }

    private function publicAccountInfo(?array $account): ?array
    {
        if (!$account) {
            return null;
        }

        if (isset($account['error'])) {
            return ['error' => $account['error']];
        }

        return [
            'billing_type' => $account['billing_type'] ?? null,
            'wallet_remaining_balance' => data_get($account, 'wallet.remaining_balance'),
            'premium_credits_remaining' => data_get($account, 'subscription.credits.premium_credits.remaining'),
            'add_on_credits_remaining' => data_get($account, 'subscription.credits.add_on_credits.remaining'),
            'usage_remaining_credits' => data_get($account, 'usage_based.remaining_credits'),
            'usage_spending_current_usd' => data_get($account, 'usage_based.spending_current_usd'),
            'usage_spending_cap_usd' => data_get($account, 'usage_based.spending_cap_usd'),
        ];
    }
}
