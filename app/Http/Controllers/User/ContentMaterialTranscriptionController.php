<?php

namespace App\Http\Controllers\User;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\ContentMaterial;
use App\Services\ContentMaterials\ContentMaterialBillingService;
use App\Services\ContentMaterials\MaterialTranscriptionService;
use App\Support\BackgroundArtisan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ContentMaterialTranscriptionController extends Controller
{
    public function submit(Request $request, int $id): JsonResponse
    {
        $material = $this->owned($request, $id);
        $material = app(MaterialTranscriptionService::class)->refresh($material);

        if ($material->transcription_status === 'completed' && filled($material->transcript)) {
            return $this->Success($material->load('folder:id,name,color')->toMaterialArray(true), '该素材已完成口播转录。');
        }

        if (in_array($material->transcription_status, ['pending', 'processing'], true)) {
            return $this->Success($material->load('folder:id,name,color')->toMaterialArray(true));
        }

        try {
            $userId = (int) $request->user('web')->id;
            if (!config('app.internal_brand') || $material->source_method !== 'link') app(ContentMaterialBillingService::class)->ensureBalance($userId, ContentMaterialBillingService::TRANSCRIPTION_FEE);
            $material->forceFill(['transcription_status' => 'pending', 'transcription_error' => null])->save();
            app(BackgroundArtisan::class)->run('content-materials:prepare-media', [(string) $material->id, (string) $userId, '--transcribe']);
        } catch (RunException|RuntimeException $e) {
            return $this->Error($e->getMessage());
        }

        return $this->Success($material->load('folder:id,name,color')->toMaterialArray(true), '转录任务已创建。');
    }

    public function status(Request $request, int $id): JsonResponse
    {
        $material = $this->owned($request, $id);
        try {
            $material = app(MaterialTranscriptionService::class)->refresh($material);
        } catch (RuntimeException $e) {
            return $this->Error($e->getMessage());
        }

        return $this->Success($material->load('folder:id,name,color')->toMaterialArray(true));
    }

    private function owned(Request $request, int $id): ContentMaterial
    {
        return ContentMaterial::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->findOrFail($id);
    }

}
