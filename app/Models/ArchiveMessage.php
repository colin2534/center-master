<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchiveMessage extends Model
{
    // 状态常量
    const STATUS_WAITING_AI = 0;
    const STATUS_WAITING_USER = 1;
    const STATUS_FAILED = -1; // AI生成失败

    protected $fillable = [
        'archive_id',
        'message',
        'status',
        'role',
        'title',
    ];

    protected $casts = [
        'message' => 'json',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
    protected $attributes = [
        'message' => '[]',
    ];

    /**
     * 关联档案
     */
    public function archive(): BelongsTo
    {
        return $this->belongsTo(Archive::class, 'archive_id');
    }

    /**
     * 获取状态名称
     */
    public static function getStatusName(int $status): string
    {
        return match ($status) {
            self::STATUS_WAITING_AI => '等待AI回复',
            self::STATUS_WAITING_USER => '等待用户发送消息',
            self::STATUS_FAILED => '生成失败',
            default => '未知状态',
        };
    }

    /**
     * 追加消息到对话记录
     */
    public function appendMessage(array $newMessage): void
    {
        $messages = $this->message ?? [];
        $messages[] = $newMessage;
        $this->message = $messages;
        $this->save();
    }

    /**
     * 获取最后一条消息
     */
    public function getLastMessage(): ?array
    {
        $messages = $this->message ?? [];
        return count($messages) > 0 ? $messages[count($messages) - 1] : null;
    }
}
