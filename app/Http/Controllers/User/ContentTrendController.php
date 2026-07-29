<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\ContentSources\ContentTrendDashboardService;
use App\Services\ContentSources\TikHubTrendDiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ContentTrendController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($request->has('refresh')) {
            $refresh = filter_var(
                $request->input('refresh'),
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            );

            if ($refresh !== null) {
                $request->merge(['refresh' => $refresh]);
            }
        }

        $data = $request->validate([
            'platform' => 'nullable|in:xiaohongshu,douyin',
            'platforms' => 'nullable|string|max:500',
            'list_type' => 'nullable|in:hot,inspiration,rising,search',
            'refresh' => 'nullable|boolean',
        ]);
        try {
            if (empty($data['platform'])) {
                $platforms = collect(explode(',', (string) ($data['platforms'] ?? '')))
                    ->map(fn (string $platform) => trim($platform))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                return $this->Success(
                    app(ContentTrendDashboardService::class)->dashboard(
                        (bool) ($data['refresh'] ?? false),
                        $platforms
                    )
                );
            }

            $service = app(TikHubTrendDiscoveryService::class);
            $result = ($data['refresh'] ?? false)
                ? $service->refresh($data['platform'], $data['list_type'] ?? 'hot')
                : $service->fetch($data['platform'], $data['list_type'] ?? 'hot');
            return $this->Success($result);
        } catch (RuntimeException $exception) {
            return $this->Error($exception->getMessage());
        }
    }
}
