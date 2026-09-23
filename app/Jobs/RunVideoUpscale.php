<?php

namespace App\Jobs;

use App\Models\VideoUpscaleTask;
use App\Services\VideoGeneration\LocalVideoUpscaleService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunVideoUpscale implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 1800;

    public function __construct(public int $taskId)
    {
        $this->onQueue('video-upscale');
    }

    public function handle(LocalVideoUpscaleService $service): void
    {
        $task = VideoUpscaleTask::query()->findOrFail($this->taskId);
        if ($task->status === 'completed') return;
        $task->update(['status' => 'processing', 'started_at' => now(), 'error_message' => null]);
        try {
            $url = $service->run($task);
            $task->update(['status' => 'completed', 'output_url' => $url, 'completed_at' => now()]);
        } catch (Throwable $e) {
            $task->update(['status' => 'failed', 'error_message' => $service->validUtf8($e->getMessage()), 'completed_at' => now()]);
            throw $e;
        }
    }
}
