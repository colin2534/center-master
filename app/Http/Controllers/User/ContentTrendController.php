<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\ContentSources\TikHubTrendDiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ContentTrendController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => 'required|in:xiaohongshu,douyin',
            'list_type' => 'nullable|in:hot,inspiration,rising,search',
            'refresh' => 'nullable|boolean',
        ]);
        try {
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
