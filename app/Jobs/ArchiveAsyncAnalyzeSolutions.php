<?php

namespace App\Jobs;

use App\Models\ArchiveAnalyze;
use App\Services\Archive\CallModel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * 异步生成咨询方案
 */
class ArchiveAsyncAnalyzeSolutions implements ShouldQueue
{
    use Queueable;

    /**
     * 任务超时时间（秒）
     */
    public $timeout = 300;

    /**
     * 尝试次数
     */
    public $tries = 3;

    /**
     * Create a new job instance.
     */
    public function __construct(
        private int $analyzeId,
        private array $messages
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $analyze = ArchiveAnalyze::find($this->analyzeId);
            if (!$analyze) {
                Log::error('ArchiveAsyncAnalyzeSolutions: Analyze not found', ['analyze_id' => $this->analyzeId]);
                return;
            }

            // 更新状态为生成中
            $analyze->solutions_status = ArchiveAnalyze::SOLUTIONS_STATUS_GENERATING;
            $analyze->save();

            // 使用CallQianWen调用AI模型生成方案
            $response = CallModel::CallQianWen($this->messages);

            if ($response) {
                // 保存生成的方案
                $analyze->solutions = $response;
                $analyze->solutions_status = ArchiveAnalyze::SOLUTIONS_STATUS_COMPLETED;
                $analyze->save();
            } else {
                // 生成失败，重置状态
                $analyze->solutions_status = ArchiveAnalyze::SOLUTIONS_STATUS_PENDING;
                $analyze->save();

                Log::error('ArchiveAsyncAnalyzeSolutions: AI response empty', ['analyze_id' => $this->analyzeId]);
            }
        } catch (\Exception $e) {
            // 发生异常，重置状态
            $analyze = ArchiveAnalyze::find($this->analyzeId);
            if ($analyze) {
                $analyze->solutions_status = ArchiveAnalyze::SOLUTIONS_STATUS_PENDING;
                $analyze->save();
            }

            Log::error('ArchiveAsyncAnalyzeSolutions: Error', [
                'analyze_id' => $this->analyzeId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
