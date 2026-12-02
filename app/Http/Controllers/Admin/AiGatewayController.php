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
                'balance' => (float) ($user->wallet?->balance ?? 0),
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
        if ($request->filled('keyword')) {
            $keyword = trim((string) $request->input('keyword'));
            $query->where(function ($q) use ($keyword) {
                $q->where('request_id', 'like', "%{$keyword}%")
                    ->orWhere('model', 'like', "%{$keyword}%")
                    ->orWhere('upstream_model', 'like', "%{$keyword}%")
                    ->orWhere('endpoint', 'like', "%{$keyword}%")
                    ->orWhere('error_message', 'like', "%{$keyword}%");

                if (is_numeric($keyword)) {
                    $q->orWhere('id', (int) $keyword)
                        ->orWhere('user_id', (int) $keyword);
                }
            });
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
        if ($request->filled('request_type')) {
            $query->where('request_type', (string) $request->input('request_type'));
        }
        if ($request->filled('created_from')) {
            $query->where('created_at', '>=', \Carbon\Carbon::parse((string) $request->input('created_from'))->startOfDay());
        }
        if ($request->filled('created_to')) {
            $query->where('created_at', '<=', \Carbon\Carbon::parse((string) $request->input('created_to'))->endOfDay());
        }

        $logs = $query->paginate((int) $request->input('per_page', 50));

        return $this->Success([
            'list' => collect($logs->items())->map(fn (AiGatewayRequestLog $log) => $this->transformLog($log))->values(),
            'total' => $logs->total(),
            'current_page' => $logs->currentPage(),
            'last_page' => $logs->lastPage(),
        ]);
    }

    public function logShow(int $id): JsonResponse
    {
        $log = AiGatewayRequestLog::with(['user', 'apiKey'])->findOrFail($id);

        return $this->Success($this->transformLog($log));
    }

    private function transformLog(AiGatewayRequestLog $log): array
    {
        return [
            'id' => $log->id,
            'request_id' => $log->request_id,
            'user_id' => $log->user_id,
            'user_name' => $log->user?->nick_name ?: ($log->user?->name ?: ''),
            'user_phone' => $log->user?->phone,
            'api_key_id' => $log->api_key_id,
            'api_key_name' => $log->apiKey?->name,
            'endpoint' => $log->endpoint,
            'method' => $log->method,
            'request_type' => $log->request_type,
            'model' => $log->model,
            'upstream_model' => $log->upstream_model,
            'status' => $log->status,
            'http_status' => $log->http_status,
            'upstream_status' => $log->upstream_status,
            'prompt_tokens' => $log->prompt_tokens,
            'completion_tokens' => $log->completion_tokens,
            'cached_tokens' => $log->cached_tokens,
            'total_tokens' => $log->total_tokens,
            'estimated_cost' => (float) ($log->estimated_cost ?? 0),
            'actual_cost' => $log->actual_cost === null ? null : (float) $log->actual_cost,
            'billed_amount' => (float) ($log->billed_amount ?? 0),
            'error_code' => $log->error_code,
            'error_message' => $log->error_message,
            'latency_ms' => $log->latency_ms,
            'ip' => $log->ip,
            'user_agent' => $log->user_agent,
            'request_body_hash' => $log->request_body_hash,
            'response_body_hash' => $log->response_body_hash,
            'created_at' => optional($log->created_at)->format(DATE_W3C),
            'updated_at' => optional($log->updated_at)->format(DATE_W3C),
        ];
    }

    public function modelPolicies(): JsonResponse
    {
        $models = collect(\App\Services\AiGateway\AiCategoryCatalog::models())->pluck('model');
        return $this->Success(AiGatewayModelPolicy::whereIn('model', $models)->orderBy('type')->orderBy('model')->get());
    }

    public function updateModelPolicy(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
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
