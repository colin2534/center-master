<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\ProductionVoice;
use App\Services\Production\BailianVoiceService;
use App\Services\Production\RunningHubService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

class ProductionVoiceController extends Controller
{
    public function index(Request $request, BailianVoiceService $service)
    {
        $configured = true;
        try { $service->integration(); } catch (RuntimeException) { $configured = false; }
        $avatarConfigured = true;
        try { app(RunningHubService::class)->integration(); } catch (RuntimeException) { $avatarConfigured = false; }
        return $this->Success(['items' => ProductionVoice::where('user_id', $request->user()->id)->where('active', true)->latest()->get(), 'configured' => $configured, 'avatar_configured' => $avatarConfigured, 'models' => BailianVoiceService::MODELS]);
    }

    public function store(Request $request, BailianVoiceService $service)
    {
        if (!config('app.internal_brand') && !in_array((string) $request->user()->id, config('production_media.allowed_user_ids', []), true)) return response()->json(['status'=>'fail','message'=>'音色管理暂未向此账号开放。'], 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'mode' => ['required', Rule::in(['existing', 'designed', 'cloned'])],
            'voice_id' => ['required_if:mode,existing', 'nullable', 'string', 'max:250'],
            'model' => ['nullable', Rule::in(BailianVoiceService::MODELS)],
            'description' => ['required_if:mode,designed', 'nullable', 'string', 'min:5', 'max:500'],
            'audio_url' => [Rule::requiredIf(fn () => $request->input('mode') === 'cloned' && !$request->hasFile('audio_file')), 'nullable', 'url:https', 'max:2000'],
            'audio_file' => [Rule::requiredIf(fn () => $request->input('mode') === 'cloned' && !$request->filled('audio_url')), 'nullable', 'file', 'mimes:wav,mp3,m4a', 'max:10240'],
            'consent' => ['accepted_if:mode,cloned'],
        ]);
        try { return $this->Success($service->create((int) $request->user()->id, $data), '音色已保存'); }
        catch (RuntimeException $e) { return response()->json(['status' => 'fail', 'message' => $e->getMessage()], 422); }
    }

    public function update(Request $request, int $id)
    {
        $voice = ProductionVoice::where('user_id', $request->user()->id)->findOrFail($id);
        $data = $request->validate(['name' => ['sometimes', 'string', 'min:1', 'max:80'], 'active' => ['sometimes', 'boolean']]);
        $voice->update($data);
        return $this->Success($voice, '音色已更新');
    }

    public function preview(Request $request, int $id)
    {
        $voice = ProductionVoice::where('user_id', $request->user()->id)->findOrFail($id);
        abort_unless($voice->preview_path && Storage::disk('local')->exists($voice->preview_path), 404);
        return Storage::disk('local')->response($voice->preview_path, null, ['Content-Type' => 'audio/wav', 'Cache-Control' => 'private, no-store']);
    }
}
