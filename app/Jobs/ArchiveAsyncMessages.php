<?php

namespace App\Jobs;

use App\Models\ArchiveMessage;
use App\Services\Archive\CallModel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * 异步调用AI模型进行对话
 */
class ArchiveAsyncMessages implements ShouldQueue
{
    use Queueable;

    /**
     * 任务超时时间（秒）
     */
    public $timeout = 3600;

    /**
     * 尝试次数
     */
    public $tries = 2;

    /**
     * Create a new job instance.
     */
    public function __construct(
        private int $messageId,
        private array $messages
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $message = ArchiveMessage::find($this->messageId);
            if (!$message) {
                Log::error('ArchiveAsyncMessages: Message not found', ['message_id' => $this->messageId]);
                return;
            }

            // 使用CallQianWen调用AI模型
            $response = CallModel::CallQianWen($this->messages);

            if ($response) {
                // 追加AI回复到对话记录
                $message->appendMessage([
                    'role' => 'assistant',
                    'content' => $response,
                ]);

                // 更新状态为等待用户发送消息
                $message->status = ArchiveMessage::STATUS_WAITING_USER;
                $message->save();
            } else {
                // AI调用失败，保持状态为等待AI回复，等待重试
                Log::error('ArchiveAsyncMessages: AI response empty', ['message_id' => $this->messageId]);
                throw new \Exception('AI response empty');
            }
        } catch (\Exception $e) {
            Log::error('ArchiveAsyncMessages: Error', [
                'message_id' => $this->messageId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 任务失败时调用（超过重试次数）
     */
    public function failed(\Throwable $exception): void
    {
        $message = ArchiveMessage::find($this->messageId);
        if ($message) {
            $message->status = ArchiveMessage::STATUS_FAILED;
            $message->save();
            Log::error('ArchiveAsyncMessages: Failed after retries', [
                'message_id' => $this->messageId,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
