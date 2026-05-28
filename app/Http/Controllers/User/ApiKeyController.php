<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AiGatewayModelPolicy;
use App\Models\AiGatewayRequestLog;
use App\Models\AiGatewayUserLimit;
use App\Models\PlatformApiKey;
use App\Services\ApiKeyProvisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApiKeyController extends Controller
{
    public function index(Request $request, ApiKeyProvisioner $provisioner): JsonResponse
    {
        $user = $request->user('web');
        $provisioner->ensureDefaultForUser($user);

        $limit = AiGatewayUserLimit::ensureForUser((int) $user->id);
        $wallet = $user->wallet()->firstOrCreate(['id' => (int) $user->id]);
        $limitData = $limit->toArray();
        $limitData['balance'] = (float) ($wallet->balance ?? 0);

        $keys = PlatformApiKey::where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->latest()
            ->get()
            ->map(fn (PlatformApiKey $key) => $this->formatKey($key));

        return $this->Success([
            'limit' => $limitData,
            'keys' => $keys,
            'models' => $this->availableModels(),
        ]);
    }

    public function create(Request $request, ApiKeyProvisioner $provisioner): JsonResponse
    {
        $user = $request->user('web');
        $validated = $request->validate([
            'name' => 'nullable|string|max:80',
            'daily_limit' => 'nullable|integer|min:1',
            'monthly_limit' => 'nullable|integer|min:1',
            'image_generation_limit' => 'nullable|integer|min:1',
            'is_default' => 'nullable|boolean',
        ]);

        [$apiKey, $plainKey] = $provisioner->createForUser(
            user: $user,
            name: $validated['name'] ?? 'API Key',
            limits: $validated,
            makeDefault: (bool) ($validated['is_default'] ?? false)
        );

        return $this->Success([
            'key' => $this->formatKey($apiKey),
            'plain_key' => $plainKey,
            'base_url' => url('/v1'),
        ]);
    }

    public function enable(Request $request, int $id): JsonResponse
    {
        $key = $this->ownedKey($request, $id);
        $key->forceFill(['status' => 'active', 'revoked_at' => null])->save();

        return $this->Success($this->formatKey($key->fresh()));
    }

    public function disable(Request $request, int $id): JsonResponse
    {
        $key = $this->ownedKey($request, $id);
        $key->forceFill(['status' => 'disabled'])->save();

        return $this->Success($this->formatKey($key->fresh()));
    }

    public function setDefault(Request $request, int $id, ApiKeyProvisioner $provisioner): JsonResponse
    {
        $key = $this->ownedKey($request, $id);

        return $this->Success($this->formatKey($provisioner->setDefault($key)));
    }

    public function reset(Request $request, int $id, ApiKeyProvisioner $provisioner): JsonResponse
    {
        $key = $this->ownedKey($request, $id);
        [$apiKey, $plainKey] = $provisioner->rotateKey($key);

        return $this->Success([
            'key' => $this->formatKey($apiKey),
            'plain_key' => $plainKey,
            'base_url' => url('/v1'),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $key = $this->ownedKey($request, $id);
        if ($key->is_default) {
            return response()->json([
                'status' => 'fail',
                'message' => '默认 API Key 不能删除，请先设置其他 Key 为默认。',
                'data' => null,
            ], 422);
        }

        $key->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();
        $key->delete();

        return $this->Success(true);
    }

    public function usage(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $logs = AiGatewayRequestLog::where('user_id', $user->id)
            ->latest()
            ->take(50)
            ->get();

        $summary = AiGatewayRequestLog::where('user_id', $user->id)
            ->select([
                DB::raw('COUNT(*) as request_count'),
                DB::raw('SUM(billed_amount) as billed_amount'),
                DB::raw("SUM(CASE WHEN request_type = 'chat' THEN 1 ELSE 0 END) as chat_count"),
                DB::raw("SUM(CASE WHEN request_type != 'chat' THEN 1 ELSE 0 END) as image_count"),
            ])
            ->first();

        return $this->Success([
            'summary' => $summary,
            'logs' => $logs,
        ]);
    }

    private function ownedKey(Request $request, int $id): PlatformApiKey
    {
        return PlatformApiKey::where('user_id', $request->user('web')->id)->findOrFail($id);
    }

    private function formatKey(PlatformApiKey $key): array
    {
        $plainKey = null;
        try {
            $plainKey = $key->plain_key_encrypted ?: null;
        } catch (\Throwable) {
            $plainKey = null;
        }

        return [
            'id' => $key->id,
            'name' => $key->name,
            'key_prefix' => $key->key_prefix.'...',
            'plain_key' => $plainKey,
            'is_default' => (bool) $key->is_default,
            'status' => $key->status,
            'daily_limit' => $key->daily_limit,
            'monthly_limit' => $key->monthly_limit,
            'image_generation_limit' => $key->image_generation_limit,
            'last_used_at' => $key->last_used_at?->format(DATE_W3C),
            'last_used_ip' => $key->last_used_ip,
            'created_at' => $key->created_at?->format(DATE_W3C),
        ];
    }

    private function availableModels(): array
    {
        return AiGatewayModelPolicy::where('enabled', true)
            ->orderBy('type')
            ->orderBy('model')
            ->get()
            ->map(fn (AiGatewayModelPolicy $policy) => [
                'model' => $policy->model,
                'type' => $policy->type,
                'billing_multiplier' => (float) $policy->billing_multiplier,
                'request_price' => (float) $policy->request_price,
                'image_price' => (float) $policy->image_price,
            ])
            ->values()
            ->all();
    }
}
