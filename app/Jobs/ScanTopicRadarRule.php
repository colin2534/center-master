<?php

namespace App\Jobs;

use App\Models\TopicRadarRun;
use App\Services\TopicRadarService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ScanTopicRadarRule implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    /**
     * @param  array<int, string>|null  $stepKeys
     */
    public function __construct(
        public readonly int $runId,
        public readonly ?string $lockOwner,
        public readonly ?array $stepKeys = null,
    ) {}

    public function handle(TopicRadarService $service): void
    {
        try {
            $service->executeRun($this->runId, $this->stepKeys);
        } finally {
            $service->releaseRunLock($this->runId, $this->lockOwner);
        }
    }

    public function failed(?Throwable $exception): void
    {
        TopicRadarRun::query()->whereKey($this->runId)->update([
            'status' => 'failed',
            'error_message' => 'The scan could not be completed.',
            'finished_at' => now(),
        ]);

        app(TopicRadarService::class)->releaseRunLock($this->runId, $this->lockOwner);
    }
}
