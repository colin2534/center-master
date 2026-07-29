<?php

namespace App\Http\Controllers\User;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Services\ApiKeyProvisioner;
use App\Services\XhsAssistantSubscriptionService;
use App\Models\AiGatewayUserLimit;
use App\Models\PlatformApiKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class XhsAssistantSubscriptionController extends Controller
{
    public function show(Request $request, XhsAssistantSubscriptionService $subscriptions): JsonResponse
    {
        return $this->Success($subscriptions->statusFor($request->user('web')));
    }

    public function purchase(
        Request $request,
        XhsAssistantSubscriptionService $subscriptions,
        ApiKeyProvisioner $keys
    ): JsonResponse {
        $user = $request->user('web');

        try {
            $data = $subscriptions->purchase($user);
            $keys->ensureDefaultForUser($user);
        } catch (RunException $exception) {
            return response()->json([
                'status' => 'fail',
                'message' => '账户余额不足，请先充值后开通小红书助手。',
                'data' => null,
            ], 422);
        }

        return $this->Success($data);
    }

    public function authorization(
        Request $request,
        XhsAssistantSubscriptionService $subscriptions,
        ApiKeyProvisioner $keys
    ): JsonResponse {
        $user = $request->user('web');
        $limit = AiGatewayUserLimit::ensureForUser((int) $user->id);
        if (! $subscriptions->isActive($limit)) {
            return response()->json([
                'error' => [
                    'code' => 'subscription_required',
                    'message' => '请先开通小红书助手会员。',
                ],
            ], 403);
        }

        $apiKey = PlatformApiKey::query()
            ->where('user_id', $user->id)
            ->where('name', '小红书助手专用授权')
            ->first();

        if (! $apiKey) {
            [$apiKey, $plainKey] = $keys->createForUser($user, '小红书助手专用授权');
        } else {
            try {
                $plainKey = (string) $apiKey->plain_key_encrypted;
            } catch (\Throwable) {
                $plainKey = '';
            }
            if (! $apiKey->isActive() || $plainKey === '') {
                [$apiKey, $plainKey] = $keys->rotateKey($apiKey);
            }
        }

        $apiKey->forceFill([
            'allowed_models' => ['gpt-5.5', 'gemini-2.5-pro', 'gpt-image-2'],
            'status' => 'active',
            'revoked_at' => null,
        ])->save();

        return $this->Success([
            'authorization_key' => $plainKey,
            'platform_url' => rtrim((string) config('app.url'), '/'),
            'status' => 'active',
            'expires_at' => $limit->xhs_assistant_expires_at?->toIso8601String(),
        ]);
    }
}
