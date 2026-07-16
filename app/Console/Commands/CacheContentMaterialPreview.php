<?php

namespace App\Console\Commands;

use App\Models\ContentMaterial;
use App\Services\ContentMaterials\ContentMaterialMediaCacheService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CacheContentMaterialPreview extends Command
{
    protected $signature = 'content-materials:cache-preview {material_id}';

    protected $description = 'Cache a content material video for stable in-site preview.';

    public function handle(ContentMaterialMediaCacheService $cache): int
    {
        $material = ContentMaterial::query()->find((int) $this->argument('material_id'));
        if (!$material) {
            $this->error('Material not found.');
            return self::FAILURE;
        }

        try {
            $cache->cache($material);
            $this->info('Preview cached.');
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            Log::warning('Content material preview cache failed.', [
                'material_id' => $material->id,
                'error' => $exception->getMessage(),
            ]);
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
