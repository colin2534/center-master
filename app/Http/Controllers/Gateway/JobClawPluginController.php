<?php

namespace App\Http\Controllers\Gateway;

use App\Http\Controllers\Controller;
use App\Models\UserWallet;
use App\Services\AiGateway\AiGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class JobClawPluginController extends Controller
{
    public function account(Request $request, AiGatewayService $gateway): JsonResponse
    {
        try {
            $apiKey = $gateway->authenticate($request);
        } catch (RuntimeException) {
            return response()->json(['error' => 'invalid_api_key'], 401);
        }

        $user = $apiKey->user()->firstOrFail();
        $wallet = UserWallet::firstOrCreate(['id' => (int) $user->id]);

        return response()->json([
            'user_id' => (string) $user->id,
            'masked_phone' => $this->maskPhone((string) $user->phone),
            'balance' => (float) $wallet->balance,
            'apply_quota' => 0,
            'trial_remaining' => 3,
            'recharge_url' => url('/user').'#/ai/workflow/recharge',
            'api_base_url' => url('/v1'),
        ]);
    }

    private function maskPhone(string $phone): string
    {
        if (mb_strlen($phone) < 7) {
            return $phone;
        }

        return mb_substr($phone, 0, 3).'****'.mb_substr($phone, -4);
    }
}
