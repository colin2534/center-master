<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Jobs\RunProductionSpeech;
use App\Models\ProductionTask;
use App\Models\ProductionVoice;
use App\Services\Production\BailianVoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ProductionSpeechController extends Controller
{
    public function store(Request $request, BailianVoiceService $service)
    {
        if (!config('app.internal_brand') && !in_array((string) $request->user()->id, config('production_media.allowed_user_ids', []), true)) return response()->json(['status'=>'fail','message'=>'语音生成功能暂未向此账号开放。'], 403);
        $data = $request->validate(['voice_id' => 'required|integer', 'text' => 'required|string|max:3000',
            'request_key' => ['required', 'string', 'min:16', 'max:80', 'regex:/^[a-zA-Z0-9-]+$/'],
            'rate' => 'nullable|numeric|min:0.5|max:2', 'volume' => 'nullable|integer|min:0|max:100', 'instruction' => 'nullable|string|max:100']);
        $voice = ProductionVoice::where('user_id', $request->user()->id)->where('active', true)->findOrFail($data['voice_id']);
        try {
            $provider = $service->integration();
            if ($voice->workspace_host !== strtolower((string) parse_url($provider->base_url, PHP_URL_HOST))) throw new RuntimeException('音色与当前百炼业务空间不一致。');
        } catch (RuntimeException $e) { return response()->json(['status' => 'fail', 'message' => $e->getMessage()], 422); }
        $task = ProductionTask::firstOrCreate(['user_id' => $request->user()->id, 'request_key' => $data['request_key']], [
            'voice_id' => $voice->id, 'kind' => 'speech', 'status' => 'queued', 'text' => $data['text'],
            'rate' => $data['rate'] ?? 1, 'volume' => $data['volume'] ?? 50, 'instruction' => $data['instruction'] ?? null,
        ]);
        if ($task->wasRecentlyCreated) {
            try { RunProductionSpeech::dispatch($task->id); }
            catch (\Throwable) { $task->update(['status' => 'failed', 'error' => '任务入队失败，未调用生成服务。']); }
        }
        return $this->Success($task->fresh(), '任务已提交');
    }

    public function index(Request $request) { return $this->Success(['items' => ProductionTask::where('user_id', $request->user()->id)->where('kind', 'speech')->latest()->limit(50)->get()]); }
    public function show(Request $request, int $id) { return $this->Success(ProductionTask::where('user_id', $request->user()->id)->findOrFail($id)); }
    public function audio(Request $request, int $id)
    {
        $task = ProductionTask::where('user_id', $request->user()->id)->findOrFail($id);
        abort_unless($task->audio_path && Storage::disk('local')->exists($task->audio_path), 404);
        return Storage::disk('local')->response($task->audio_path, null, ['Content-Type' => 'audio/wav', 'Cache-Control' => 'private, no-store']);
    }
}
