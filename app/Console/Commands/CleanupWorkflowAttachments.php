<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Attachment;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class CleanupWorkflowAttachments extends Command
{
    protected $signature = 'workflow:cleanup-attachments';
    protected $description = '清理创建超过 2 小时的临时工作流附件';

    public function handle()
    {
        $this->info('🚀 开始清理过期工作流附件...');

        // 1. 设置 2 小时缓冲期
        $expiryTime = Carbon::now()->subHours(2);

        // 2. 根据 DDL 字段 file_class 进行筛选
        $attachments = Attachment::where('file_class', 'upload_file')
            ->where('created_at', '<', $expiryTime)
            ->get();

        if ($attachments->isEmpty()) {
            $this->info('✅ 没有发现需要清理的过期附件。');
            return 0;
        }

        $count = 0;
        foreach ($attachments as $attachment) {
            try {
                // 3. 根据 DDL 结构拼接物理路径
                // disk_path 是目录（如 2026/04/09），file_save_name 是随机文件名
                $fullPath = $attachment->disk_path . '/' . $attachment->file_save_name;

                // 4. 执行物理删除
                if ($attachment->disk && $fullPath) {
                    if (Storage::disk($attachment->disk)->exists($fullPath)) {
                        Storage::disk($attachment->disk)->delete($fullPath);
                    }
                }

                // 5. 删除数据库记录
                $attachment->delete();
                $count++;
            } catch (\Exception $e) {
                Log::error("清理附件失败 [ID: {$attachment->id}]: " . $e->getMessage());
                $this->error("清理失败 ID: {$attachment->id}");
            }
        }

        $this->info("✨ 清理完成！成功删除 {$count} 条过期记录及其物理文件。");
        return 0;
    }
}
