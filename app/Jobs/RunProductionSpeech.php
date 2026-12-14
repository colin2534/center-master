<?php

namespace App\Jobs;

use App\Models\ProductionTask;
use App\Models\ProductionVoice;
use App\Services\Production\BailianVoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class RunProductionSpeech implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 300;
    public function __construct(public int $taskId) {
        if (config('production_media.queue_connection')) {
            $this->onConnection(config('production_media.queue_connection'))->onQueue(config('production_media.queue_name'));
        }
    }
    public function handle(BailianVoiceService $service): void
    {
        if (!ProductionTask::whereKey($this->taskId)->where('status', 'queued')->update(['status' => 'processing'])) return;
        $task = ProductionTask::findOrFail($this->taskId);
        try {
            $voice = ProductionVoice::where('user_id', $task->user_id)->findOrFail($task->voice_id);
            $bytes = $service->synthesize($voice, $task->text, (float) $task->rate, (int) $task->volume, $task->instruction);
            $path = 'production/'.$task->user_id.'/'.Str::uuid().'.wav';
            if (!Storage::disk('local')->put($path, $bytes)) throw new \RuntimeException('音频保存失败，请检查服务商记录。');
            $task->update(['audio_path' => $path, 'status' => 'completed', 'error' => null]);
        } catch (Throwable $e) {
            $task->update(['status' => 'failed', 'error' => mb_substr($e instanceof \RuntimeException ? $e->getMessage() : '任务失败，请检查服务商记录；不会自动重复提交。', 0, 350)]);
        }
    }
}
