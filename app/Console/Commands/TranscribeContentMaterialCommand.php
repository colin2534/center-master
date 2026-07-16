<?php

namespace App\Console\Commands;

use App\Jobs\TranscribeContentMaterial;
use App\Services\ContentMaterials\ContentMaterialBillingService;
use App\Services\ContentMaterials\MaterialTranscriptionService;
use Illuminate\Console\Command;

class TranscribeContentMaterialCommand extends Command
{
    protected $signature = 'content-materials:transcribe {material_id} {user_id}';

    protected $description = 'Transcribe a content material video in a detached process.';

    public function handle(MaterialTranscriptionService $transcription, ContentMaterialBillingService $billing): int
    {
        (new TranscribeContentMaterial(
            (int) $this->argument('material_id'),
            (int) $this->argument('user_id'),
        ))->handle($transcription, $billing);

        return self::SUCCESS;
    }
}
