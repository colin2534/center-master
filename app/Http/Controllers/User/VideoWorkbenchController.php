<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\VideoGeneration\VideoWorkbenchPlanningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class VideoWorkbenchController extends Controller
{
    public function plan(Request $request, VideoWorkbenchPlanningService $service): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:lead-video,short-drama'],
            'title' => ['nullable', 'string', 'max:500'],
            'script' => ['required', 'string', 'min:5', 'max:30000'],
            'visual_style' => ['nullable', 'string', 'max:500'],
            'content_style' => ['nullable', 'string', 'max:500'],
            'model' => ['required', 'string', 'max:160'],
        ]);

        try {
            return $this->Success($service->plan($request->user('web'), $data), '脚本和资产已重新规划。');
        } catch (RuntimeException $exception) {
            return response()->json(['status' => 'fail', 'message' => $exception->getMessage(), 'data' => null], 422);
        }
    }
}
