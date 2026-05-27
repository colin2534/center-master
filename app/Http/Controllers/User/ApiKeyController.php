<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AiGatewayModelPolicy;
use App\Models\AiGatewayRequestLog;
use App\Models\AiGatewayUserLimit;
use App\Models\PlatformApiKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApiKeyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $limit = AiGatewayUserLimit::ensureForUser((int) $user->id);
        $wallet = $user->wallet()->firstOrCreate(['id' => (int) $user->id]);
        $limitData = $limit->toArray();
        $limitData['balance'] = (float) ($wallet->balance ?? 0);
        $keys = PlatformApiKey::where('user_id', $user->id)
            ->latest()
            ->get()
            ->map(fn (PlatformApiKey $key) => $this->formatKey($key));

        return $this->Success([
            'limit' => $limitData,
            'keys' => $keys,
            'models' => $this->availableModels(),
        ]);
    }

    public function create(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $validated = $request->validate([
            'name' => 'nullable|string|max:80',
            'daily_limit' => 'nullable|integer|min:1',
            'monthly_limit' => 'nullable|integer|min:1',
            'image_generation_limit' => 'nullable|integer|min:1',
        ]);

        $plainKey = PlatformApiKey::generatePlainKey();
        $apiKey = PlatformApiKey::create([
            'user_id' => $user->id,
            'name' => $validated['name'] ?? 'Default Key',
            'key_prefix' => PlatformApiKey::prefixFor($plainKey),
            'key_hash' => PlatformApiKey::hashPlainKey($plainKey),
            'status' => 'active',
            'daily_limit' => $validated['daily_limit'] ?? null,
            'monthly_limit' => $validated['monthly_limit'] ?? null,
            'image_generation_limit' => $validated['image_generation_limit'] ?? null,
        ]);

        AiGatewayUserLimit::ensureForUser((int) $user->id);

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

        return $this->Success($this->formatKey($key));
    }

    public function disable(Request $request, int $id): JsonResponse
    {
        $key = $this->ownedKey($request, $id);
        $key->forceFill(['status' => 'disabled'])->save();

        return $this->Success($this->formatKey($key));
    }

    public function reset(Request $request, int $id): JsonResponse
    {
        $key = $this->ownedKey($request, $id);
        $plainKey = PlatformApiKey::generatePlainKey();
        $key->forceFill([
            'key_prefix' => PlatformApiKey::prefixFor($plainKey),
            'key_hash' => PlatformApiKey::hashPlainKey($plainKey),
            'status' => 'active',
            'revoked_at' => null,
        ])->save();

        return $this->Success([
            'key' => $this->formatKey($key),
            'plain_key' => $plainKey,
            'base_url' => url('/v1'),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $key = $this->ownedKey($request, $id);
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
        return [
            'id' => $key->id,
            'name' => $key->name,
            'key_prefix' => $key->key_prefix.'...',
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
