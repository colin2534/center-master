<?php

namespace App\Console\Commands;

use App\Jobs\TranscribeContentMaterial;
use App\Models\ContentMaterial;
use App\Services\ContentMaterials\ContentMaterialBillingService;
use App\Services\ContentMaterials\ContentMaterialMediaCacheService;
use App\Services\ContentMaterials\MaterialTranscriptionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PrepareContentMaterialMedia extends Command
{
    protected $signature = 'content-materials:prepare-media {material_id} {user_id?} {--transcribe}';

    protected $description = 'Resolve, cache, and optionally transcribe a content material video.';

    public function handle(
        ContentMaterialMediaCacheService $cache,
        MaterialTranscriptionService $transcription,
        ContentMaterialBillingService $billing,
    ): int {
        $material = ContentMaterial::query()->find((int) $this->argument('material_id'));
        if (!$material) {
            $this->error('Material not found.');
            return self::FAILURE;
        }

        try {
            $cache->cache($material);
            $material = $material->fresh();

            if ($this->option('transcribe')) {
                $userId = (int) ($this->argument('user_id') ?: $material->user_id);
                (new TranscribeContentMaterial((int) $material->id, $userId))->handle($transcription, $billing);
            }

            $this->info('Media prepared.');
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            Log::warning('Content material media preparation failed.', [
                'material_id' => $material->id,
                'user_id' => $material->user_id,
                'transcribe' => (bool) $this->option('transcribe'),
                'error' => $exception->getMessage(),
            ]);

            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
