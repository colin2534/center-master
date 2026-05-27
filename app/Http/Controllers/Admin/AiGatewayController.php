<?php

namespace App\Http\Controllers\Admin;

use App\Models\AiGatewayRequestLog;
use App\Models\AiGatewayModelPolicy;
use App\Models\AiGatewayUserLimit;
use App\Models\PlatformApiKey;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiGatewayController extends AdminBaseController
{
    public function users(Request $request): JsonResponse
    {
        $users = User::query()
            ->with('wallet')
            ->latest()
            ->paginate((int) $request->input('per_page', 20));

        $items = collect($users->items())->map(function (User $user) {
            $limit = AiGatewayUserLimit::ensureForUser((int) $user->id);
            return [
                'id' => $user->id,
                'phone' => $user->phone,
                'nick_name' => $user->nick_name,
                'status' => $limit->status,
                'balance' => $limit->balance,
                'daily_limit' => $limit->daily_limit,
                'monthly_limit' => $limit->monthly_limit,
                'daily_image_limit' => $limit->daily_image_limit,
                'monthly_image_limit' => $limit->monthly_image_limit,
                'keys_count' => PlatformApiKey::where('user_id', $user->id)->count(),
            ];
        });

        return $this->Success([
            'list' => $items,
            'total' => $users->total(),
            'current_page' => $users->currentPage(),
            'last_page' => $users->lastPage(),
        ]);
    }

    public function apiKeys(Request $request): JsonResponse
    {
        $query = PlatformApiKey::with('user')->latest();
        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        return $this->Success($query->paginate((int) $request->input('per_page', 50)));
    }

    public function logs(Request $request): JsonResponse
    {
        $query = AiGatewayRequestLog::with(['user', 'apiKey'])->latest();
        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }
        if ($request->filled('api_key_id')) {
            $query->where('api_key_id', (int) $request->input('api_key_id'));
        }

        return $this->Success($query->paginate((int) $request->input('per_page', 50)));
    }

    public function modelPolicies(): JsonResponse
    {
        return $this->Success(AiGatewayModelPolicy::orderBy('type')->orderBy('model')->get());
    }

    public function updateModelPolicy(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => 'nullable|boolean',
            'upstream_model' => 'nullable|string|max:120',
            'input_token_price' => 'nullable|numeric|min:0',
            'output_token_price' => 'nullable|numeric|min:0',
            'cached_input_token_price' => 'nullable|numeric|min:0',
            'token_price_unit' => 'nullable|integer|min:1',
            'image_price' => 'nullable|numeric|min:0',
            'request_price' => 'nullable|numeric|min:0',
            'billing_multiplier' => 'nullable|numeric|min:0',
        ]);

        $policy = AiGatewayModelPolicy::findOrFail($id);
        $policy->fill($validated)->save();

        return $this->Success($policy);
    }

    public function updateUserLimit(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'nullable|in:active,disabled',
            'balance' => 'nullable|numeric|min:0',
            'daily_limit' => 'nullable|integer|min:0',
            'monthly_limit' => 'nullable|integer|min:0',
            'daily_image_limit' => 'nullable|integer|min:0',
            'monthly_image_limit' => 'nullable|integer|min:0',
        ]);

        $limit = AiGatewayUserLimit::ensureForUser($id);
        $limit->fill($validated)->save();

        return $this->Success($limit);
    }

    public function disableUser(int $id): JsonResponse
    {
        $limit = AiGatewayUserLimit::ensureForUser($id);
        $limit->forceFill(['status' => 'disabled'])->save();

        return $this->Success($limit);
    }

    public function enableUser(int $id): JsonResponse
    {
        $limit = AiGatewayUserLimit::ensureForUser($id);
        $limit->forceFill(['status' => 'active'])->save();

        return $this->Success($limit);
    }

    public function disableKey(int $id): JsonResponse
    {
        $key = PlatformApiKey::findOrFail($id);
        $key->forceFill(['status' => 'disabled'])->save();

        return $this->Success($key);
    }

    public function enableKey(int $id): JsonResponse
    {
        $key = PlatformApiKey::findOrFail($id);
        $key->forceFill(['status' => 'active', 'revoked_at' => null])->save();

        return $this->Success($key);
    }
}
