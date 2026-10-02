<?php

namespace App\Http\Controllers\Gateway;

use App\Http\Controllers\Controller;
use App\Models\AiGatewayUserLimit;
use App\Models\GoofishAssistantAuthorizationSession;
use App\Models\GoofishAssistantDevice;
use App\Services\GoofishAssistantSubscriptionService;
use App\Services\GoofishAssistantImagePrompt;
use App\Services\AiGateway\AiGatewayService;
use App\Services\UserActions;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GoofishAssistantAccessController extends Controller
{
    public function createSession(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:200'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);
        $session = GoofishAssistantAuthorizationSession::begin($data['device_id'], $data['device_name']);

        return response()->json(['data' => [
            'session_id' => $session->id,
            'user_code' => $session->user_code,
            'authorization_url' => rtrim((string) config('app.url'), '/').'/user#/marketing/goofish-assistant?connect=1&code='.$session->user_code,
            'expires_at' => $session->expires_at->toIso8601String(),
        ]], 201);
    }

    public function exchange(Request $request, string $session): JsonResponse
    {
        $data = $request->validate(['device_id' => ['required', 'string', 'max:200']]);
        $item = GoofishAssistantAuthorizationSession::query()->findOrFail($session);
        if (! hash_equals($item->device_identifier_hash, GoofishAssistantDevice::identifierHash($data['device_id']))) {
            return $this->accessError('device_mismatch', '设备信息不匹配。', 403);
        }
        if ($item->expires_at->isPast()) return $this->accessError('authorization_expired', '授权已过期，请重新登录。', 410);
        if ($item->status !== 'approved' || ! $item->device_token_encrypted) {
            return response()->json(['data' => ['status' => $item->status]], 202);
        }

        $token = $item->device_token_encrypted;
        $item->forceFill(['status' => 'consumed', 'consumed_at' => now(), 'device_token_encrypted' => null])->save();

        return response()->json(['data' => ['status' => 'active', 'device_token' => $token]]);
    }

    public function profile(Request $request, GoofishAssistantSubscriptionService $service): JsonResponse
    {
        $device = $this->authenticate($request);
        if (! $device) return $this->accessError('invalid_device_token', '登录已失效，请重新登录。', 401);
        $limit = AiGatewayUserLimit::ensureForUser((int) $device->user_id);
        if (! $service->isActive($limit)) return $this->accessError('subscription_required', '闲鱼助手会员未开通或已到期。', 403);
        $device->forceFill(['last_used_at' => now()])->save();
        $user = $device->user()->with('wallet')->firstOrFail();

        return response()->json(['data' => [
            'user_id' => (int) $user->id,
            'display_name' => (string) ($user->nick_name ?: '用户 '.$user->id),
            'balance' => round((float) ($user->wallet?->balance ?? 0), 4),
            'device' => ['id' => $device->id, 'name' => $device->name],
            'subscription' => $service->statusFor($user),
            'capabilities' => ['capture' => true, 'ai_rewrite' => true, 'image_edit' => true],
        ]]);
    }

    public function logout(Request $request): JsonResponse
    {
        $device = $this->authenticate($request);
        if (! $device) return $this->accessError('invalid_device_token', '当前已经离线。', 401);
        $device->forceFill(['revoked_at' => now()])->save();

        return response()->json(['data' => ['online' => false]]);
    }

    public function imageEdit(
        Request $request,
        GoofishAssistantSubscriptionService $subscriptions,
        AiGatewayService $gateway,
        GoofishAssistantImagePrompt $prompts
    ) {
        @set_time_limit(300);
        $device = $this->authenticate($request);
        if (! $device) return $this->accessError('invalid_device_token', '登录已失效，请重新登录。', 401);
        $limit = AiGatewayUserLimit::ensureForUser((int) $device->user_id);
        if (! $subscriptions->isActive($limit)) return $this->accessError('subscription_required', '闲鱼助手会员未开通或已到期。', 403);
        $request->validate([
            'prompt' => ['required', 'string', 'max:5000'],
            'model' => ['nullable', 'string', 'max:80'],
            'image' => ['required', 'file', 'image', 'max:20480'],
        ]);
        $request->merge(['prompt' => $prompts->build((string) $request->input('prompt'))]);

        $price = round((float) config('goofish_assistant.image_edit_price', 0.3), 4);
        $wallet = UserWallet::firstOrCreate(['id' => (int) $device->user_id]);
        if ((float) $wallet->balance < $price) {
            return $this->accessError('insufficient_balance', '余额不足，请充值后再进行图片二创。', 402);
        }

        $response = $gateway->forwardGoofishImageEdit($request);
        if (! $response->successful()) {
            return $this->accessError('image_edit_failed', '图片二创服务暂时不可用，本次未扣费。', 502);
        }

        app(UserActions::class)->walletChange(
            'balance', (int) $device->user_id, false, $price, '闲鱼助手图片二创', null,
            UserTransaction::TransactionType_GoofishAssistantImageEdit,
            ['source' => 'goofish_assistant_image_edit', 'price' => $price], now()
        );
        $device->forceFill(['last_used_at' => now()])->save();

        return response($response->body(), $response->status())
            ->withHeaders(['Content-Type' => $response->header('Content-Type', 'application/json')]);
    }

    public function authenticate(Request $request): ?GoofishAssistantDevice
    {
        return GoofishAssistantDevice::authenticate((string) $request->bearerToken());
    }

    private function accessError(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}
