<?php

namespace App\Http\Controllers\Gateway;

use App\Http\Controllers\Controller;
use App\Models\AiGatewayUserLimit;
use App\Services\AiGateway\AiGatewayService;
use App\Services\XhsAssistantSubscriptionService;
use Illuminate\Http\Request;
use RuntimeException;

class XhsAssistantAccessController extends Controller
{
    public function profile(
        Request $request,
        AiGatewayService $gateway,
        XhsAssistantSubscriptionService $subscriptions
    )
    {
        try {
            $apiKey = $gateway->authenticate($request);
        } catch (RuntimeException) {
            return $this->errorResponse('invalid_api_key', '平台授权已失效，请重新填写授权密钥。', 401);
        }

        $limit = AiGatewayUserLimit::ensureForUser((int) $apiKey->user_id);
        if ($limit->status !== 'active') {
            return $this->errorResponse('account_disabled', '当前账号没有小红书助手的 AI 使用权限，请联系管理员开通。', 403);
        }
        if (! $subscriptions->isActive($limit)) {
            return $this->errorResponse('subscription_required', '小红书助手会员未开通或已到期，请先开通会员。', 403);
        }

        $user = $apiKey->user()->with('wallet')->firstOrFail();

        return response()->json([
            'data' => [
                'user_id' => (int) $user->id,
                'display_name' => (string) ($user->nick_name ?: '用户 '.$user->id),
                'balance' => round((float) ($user->wallet?->balance ?? 0), 4),
                'permission_status' => 'active',
                'api_key_name' => (string) $apiKey->name,
                'subscription' => $subscriptions->statusFor($user),
                'capabilities' => [
                    'local_capture' => true,
                    'ai_rewrite' => true,
                    'image_analysis' => true,
                    'image_edit' => true,
                ],
            ],
        ]);
    }

    private function errorResponse(string $code, string $message, int $status)
    {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status);
    }
}
