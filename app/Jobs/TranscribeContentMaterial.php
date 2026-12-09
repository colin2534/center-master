<?php

namespace App\Jobs;

use App\Models\ContentMaterial;
use App\Services\ContentMaterials\ContentMaterialBillingService;
use App\Services\ContentMaterials\MaterialTranscriptionService;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class TranscribeContentMaterial
{
    use Queueable;

    public function __construct(
        private readonly int $materialId,
        private readonly int $userId,
    ) {
    }

    public function handle(MaterialTranscriptionService $transcription, ContentMaterialBillingService $billing): void
    {
        $material = ContentMaterial::query()
            ->where('id', $this->materialId)
            ->where('user_id', $this->userId)
            ->first();

        if (!$material || ($material->transcription_status === 'completed' && filled($material->transcript))) {
            return;
        }

        try {
            $completed = $transcription->submit($material);
            if (!config('app.internal_brand') || $completed->source_method !== 'link') {
                $billing->ensureBalance($this->userId, ContentMaterialBillingService::TRANSCRIPTION_FEE);
                $billing->chargeTranscription($this->userId, (int) $completed->id);
            }
        } catch (\Throwable $exception) {
            $material->refresh();
            if ($material->transcription_status !== 'failed' || blank($material->transcription_error)) {
                $material->forceFill([
                    'transcription_status' => 'failed',
                    'transcription_error' => '转录任务执行失败，请稍后重试。',
                ])->save();
            }
            Log::warning('Material transcription failed.', [
                'material_id' => $this->materialId,
                'user_id' => $this->userId,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
