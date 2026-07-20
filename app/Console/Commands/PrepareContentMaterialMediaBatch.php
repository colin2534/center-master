<?php

namespace App\Console\Commands;

use App\Jobs\TranscribeContentMaterial;
use App\Models\ContentMaterial;
use App\Services\ContentMaterials\ContentMaterialBillingService;
use App\Services\ContentMaterials\ContentMaterialMediaCacheService;
use App\Services\ContentMaterials\MaterialTranscriptionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PrepareContentMaterialMediaBatch extends Command
{
    protected $signature = 'content-materials:prepare-media-batch {user_id} {material_ids*} {--transcribe}';

    protected $description = 'Prepare content material media in sequence to avoid overloading upstream services.';

    public function handle(
        ContentMaterialMediaCacheService $cache,
        MaterialTranscriptionService $transcription,
        ContentMaterialBillingService $billing,
    ): int {
        $userId = (int) $this->argument('user_id');
        $ids = array_values(array_unique(array_map('intval', (array) $this->argument('material_ids'))));

        foreach ($ids as $id) {
            $material = ContentMaterial::query()
                ->where('id', $id)
                ->where('user_id', $userId)
                ->first();

            if (!$material) {
                continue;
            }

            try {
                if ($this->option('transcribe')) {
                    (new TranscribeContentMaterial((int) $material->id, $userId))->handle($transcription, $billing);
                } else {
                    $cache->cache($material);
                }
                $this->info("Prepared material {$material->id}.");
            } catch (\Throwable $exception) {
                Log::warning('Content material batch preparation failed.', [
                    'material_id' => $material->id,
                    'user_id' => $userId,
                    'transcribe' => (bool) $this->option('transcribe'),
                    'error' => $exception->getMessage(),
                ]);
                $this->warn("Material {$material->id} failed: {$exception->getMessage()}");
            }

            if ($this->option('transcribe')) {
                sleep(1);
            }
        }

        return self::SUCCESS;
    }
}
