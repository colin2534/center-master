<?php

namespace App\Console\Commands;

use App\Models\WorkflowV2;
use App\Services\WorkFlowV2\Events\Event;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WorkflowV2Sync extends Command
{
    protected $signature = 'app:workflow-v2-sync';

    protected $description = '工作流v2 同步状态';

    public function handle()
    {
        $syncLock = Cache::lock('workflow-v2-sync-lock', 600);
        try {
            $syncLock->get([$this, 'exec']);
        } finally {
            $syncLock->release();
        }
    }

    public function exec()
    {
        $list = WorkflowV2::query()->where('status', 0)->get();
        foreach ($list as $item) {
            try {
                DB::transaction(function () use ($item) {
                    $wf = WorkflowV2::query()->lockForUpdate()->find($item->id); // 重新查一下，加锁，避免多线程冲突
                    if ($wf->status == 0) {
                        $wf_config = config('workflow_v2.workflow.'.$wf->id);
                        /** @var Event $class */
                        $class = $wf_config['class'];
                        if (empty($class)) {
                            Log::channel('errorlog')->error('工作流配置异常');
                        }
                        // 执行扩展，有扩展去检查更新信息
                        $res = $class::Check($wf, $wf_config);
                        // 存储结果
                        if ($res['status'] != 0) {
                            $wf->status = $res['status'];
                            $wf->output_data = $res['output_data'];
                            $wf->save();
                            // 执行扣费
                            $class::Deduction($wf, $wf_config);
                        }
                    }
                });
            } catch (\Exception $e) {
                Log::channel('errorlog')->error('['.self::class.'::exec] '.$e->getMessage(), $e->getTrace());
            }
        }
    }
}
