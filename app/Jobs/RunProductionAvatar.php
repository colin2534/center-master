<?php
namespace App\Jobs;

use App\Models\ProductionAvatarTask;
use App\Models\ProductionVoice;
use App\Services\Production\BailianVoiceService;
use App\Services\Production\RunningHubService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class RunProductionAvatar implements ShouldQueue
{
    use Queueable;
    public int $tries=1;
    public int $timeout=300;
    public function __construct(public int $taskId) {
        if (config('production_media.queue_connection')) {
            $this->onConnection(config('production_media.queue_connection'))->onQueue(config('production_media.queue_name'));
        }
    }
    public function handle(BailianVoiceService $speech, RunningHubService $hub): void {
        $task=ProductionAvatarTask::find($this->taskId);
        if (!$task || !in_array($task->status,['queued','video'],true)) return;
        try {
            if ($task->status==='video') {
                $url=$hub->output($hub->integration(),$task->external_task_id);
                if (!$url) {
                    if ($task->polls>=240) throw new RuntimeException('查询超过两小时，请凭任务 ID 在服务商查看；不会重新生成。');
                    $task->increment('polls'); self::dispatch($task->id)->delay(now()->addSeconds(30)); return;
                }
                $file=$hub->download($url);
                try { $path='production/'.$task->user_id.'/'.Str::uuid().'.mp4'; $stream=fopen($file,'rb');
                    try { if (!Storage::disk('local')->put($path,$stream)) throw new RuntimeException('视频保存失败，可重新查询结果。'); }
                    finally { if (is_resource($stream)) fclose($stream); }
                } finally { @unlink($file); }
                $task->update(['video_path'=>$path,'status'=>'completed','error'=>null]); return;
            }
            $lock=Cache::store(config('production_media.lock_store'))->lock('production-avatar-submission',300);
            if (!$lock->get()) { self::dispatch($task->id)->delay(now()->addSeconds(30)); return; }
            try {
                if (ProductionAvatarTask::where('id','!=',$task->id)->whereIn('status',['speech','submitting','video'])->exists()) {
                    $task->update(['error'=>'等待前一个数字人任务完成。']); self::dispatch($task->id)->delay(now()->addSeconds(30)); return;
                }
                if (!ProductionAvatarTask::whereKey($task->id)->where('status','queued')->update(['status'=>'speech','error'=>null])) return;
                $task->refresh(); $provider=$hub->integration();
                if ($task->audio_path) $audio=Storage::disk('local')->get($task->audio_path);
                else {
                    $voice=ProductionVoice::where('user_id',$task->user_id)->findOrFail($task->voice_id);
                    $audio=$speech->synthesize($voice,$task->text,(float)$task->rate,(int)$task->volume,$task->instruction);
                    $audioPath='production/'.$task->user_id.'/'.Str::uuid().'.wav';
                    if (!Storage::disk('local')->put($audioPath,$audio)) throw new RuntimeException('配音保存失败，请检查服务商记录。');
                    $task->update(['audio_path'=>$audioPath]);
                }
                $seconds=$hub->duration($audio); if ($seconds>RunningHubService::MAX_AUDIO_SECONDS) throw new RuntimeException('配音超过 180 秒，已保留配音，未提交视频生成。');
                $image=$hub->upload($provider,Storage::disk('local')->get($task->image_path),'portrait.jpg','image/jpeg');
                $audioName=$hub->upload($provider,$audio,'speech.wav','audio/wav');
                $task->update(['status'=>'submitting']);
                $body=$hub->create($provider,$image,$audioName,$task->ratio,$seconds);
                if ((string)($body['code']??'')==='421' && !data_get($body,'data.taskId')) {
                    if ($task->polls>=240) throw new RuntimeException('RunningHub 并发名额等待超过两小时，配音已保留。');
                    $task->update(['status'=>'queued','polls'=>$task->polls+1,'error'=>'生成名额已满，等待自动继续；配音已保留。']);
                    self::dispatch($task->id)->delay(now()->addSeconds(30)); return;
                }
                $external=data_get($body,'data.taskId');
                if ((isset($body['code']) && !in_array((string)$body['code'],['0','200'],true)) || !$external) throw new RuntimeException('RunningHub 提交结果不确定，请检查平台记录，避免重复生成。');
                $task->update(['status'=>'video','external_task_id'=>(string)$external,'polls'=>0,'error'=>null]);
                self::dispatch($task->id)->delay(now()->addSeconds(30));
            } finally { $lock->release(); }
        } catch (Throwable $e) {
            $task->update(['status'=>'failed','error'=>mb_substr($e instanceof RuntimeException?$e->getMessage():'任务失败，请检查服务商记录；不会自动重复提交。',0,350)]);
        }
    }
}
