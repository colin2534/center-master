<?php

namespace App\Http\Controllers\User;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\AiGatewayUserLimit;
use App\Models\GoofishAssistantAuthorizationSession;
use App\Models\GoofishAssistantDevice;
use App\Services\GoofishAssistantSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class GoofishAssistantSubscriptionController extends Controller
{
    public function show(Request $request, GoofishAssistantSubscriptionService $service): JsonResponse
    {
        return $this->Success($service->statusFor($request->user('web')));
    }

    public function purchase(Request $request, GoofishAssistantSubscriptionService $service): JsonResponse
    {
        try {
            return $this->Success($service->purchase($request->user('web')));
        } catch (RunException) {
            return response()->json(['status' => 'fail', 'message' => '账户余额不足，请先充值后开通闲鱼助手。'], 422);
        }
    }

    public function authorizeDevice(Request $request, GoofishAssistantSubscriptionService $service): JsonResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'size:8']]);
        $user = $request->user('web');
        $limit = AiGatewayUserLimit::ensureForUser((int) $user->id);
        if (! $service->isActive($limit)) {
            return response()->json(['error' => ['code' => 'subscription_required', 'message' => '请先开通闲鱼助手会员。']], 403);
        }

        $session = GoofishAssistantAuthorizationSession::query()
            ->where('user_code', strtoupper($validated['code']))
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->firstOrFail();
        [$device, $token] = GoofishAssistantDevice::issueForHash($user, $session->device_identifier_hash, $session->device_name);
        $session->forceFill([
            'user_id' => $user->id,
            'status' => 'approved',
            'device_token_encrypted' => $token,
            'approved_at' => now(),
        ])->save();

        return $this->Success(['device_id' => $device->id, 'status' => 'approved']);
    }

    public function authorizePage(Request $request, GoofishAssistantSubscriptionService $service): Response
    {
        $code = strtoupper((string) $request->query('code'));
        $user = $request->user('web');
        $limit = AiGatewayUserLimit::ensureForUser((int) $user->id);
        if (! $service->isActive($limit)) {
            return $this->authorizationHtml(
                '尚未开通闲鱼助手',
                '请先开通闲鱼助手会员，再授权当前插件。',
                false,
                '/user#/marketing/goofish-assistant?code='.rawurlencode($code),
                '开通会员并授权',
            );
        }

        $session = GoofishAssistantAuthorizationSession::query()
            ->where('user_code', $code)->where('status', 'pending')->where('expires_at', '>', now())->first();
        if (! $session) {
            return $this->authorizationHtml('授权链接已失效', '请返回闲鱼助手重新点击登录。', false);
        }
        [, $token] = GoofishAssistantDevice::issueForHash($user, $session->device_identifier_hash, $session->device_name);
        $session->forceFill(['user_id' => $user->id, 'status' => 'approved',
            'device_token_encrypted' => $token, 'approved_at' => now()])->save();

        return $this->authorizationHtml('授权成功', '当前电脑已上线，可以关闭此页面并返回闲鱼助手。', true);
    }

    private function authorizationHtml(string $title, string $message, bool $success, ?string $actionUrl = null, ?string $actionLabel = null): Response
    {
        $color = $success ? '#16845b' : '#b45309';
        $html = '<!doctype html><html lang="zh-CN"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>'.e($title).'</title><body style="margin:0;background:#f5f7fa;font-family:Arial,Microsoft YaHei,sans-serif;color:#172033">'
            .'<main style="max-width:520px;margin:12vh auto;padding:32px;background:#fff;border:1px solid #e5e7eb;border-radius:8px;text-align:center">'
            .'<div style="font-size:14px;color:#1769e0;font-weight:700">鲸贝 AI+ 闲鱼助手</div>'
            .'<h1 style="font-size:24px;color:'.$color.'">'.e($title).'</h1><p style="line-height:1.8;color:#64748b">'.e($message).'</p>'
            .($actionUrl ? '<a href="'.e($actionUrl).'" style="display:inline-block;padding:12px 20px;background:#087f8c;color:white;border-radius:6px;text-decoration:none">'.e($actionLabel).'</a>' : '')
            .'</main></body></html>';

        return response($html);
    }

    public function devices(Request $request): JsonResponse
    {
        return $this->Success(GoofishAssistantDevice::query()->where('user_id', $request->user('web')->id)
            ->latest()->get()->map(fn ($device) => [
                'id' => $device->id, 'name' => $device->name, 'active' => $device->isActive(),
                'last_used_at' => $device->last_used_at?->toIso8601String(),
            ]));
    }

    public function revoke(Request $request, int $device): JsonResponse
    {
        $item = GoofishAssistantDevice::query()->where('user_id', $request->user('web')->id)->findOrFail($device);
        $item->forceFill(['revoked_at' => now()])->save();

        return $this->Success(['revoked' => true]);
    }
}
