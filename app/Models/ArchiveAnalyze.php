<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchiveAnalyze extends Model
{

    // 生成状态常量
    const SOLUTIONS_STATUS_PENDING = 0;
    const SOLUTIONS_STATUS_GENERATING = 1;
    const SOLUTIONS_STATUS_COMPLETED = 2;

    // 总结分析状态常量
    const SUMMARY_STATUS_PENDING = 0;
    const SUMMARY_STATUS_GENERATING = 1;
    const SUMMARY_STATUS_COMPLETED = 2;

    // 咨询状态常量
    const STATUS_IN_PROGRESS = 0;
    const STATUS_COMPLETED = 1;

    protected $fillable = [
        'archive_id',
        'solutions',
        'solutions_status',
        'message_id',
        'message_history',
        'file_audio_id',
        'summary',
        'summary_status',
        'status',
    ];

    protected $casts = [
        'message_history' => 'json',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
    protected $attributes = [
        'message_history' => '[]',
    ];

    /**
     * 关联档案
     */
    public function archive(): BelongsTo
    {
        return $this->belongsTo(Archive::class, 'archive_id');
    }

    /**
     * 关联当前AI对话
     */
    public function currentMessage(): BelongsTo
    {
        return $this->belongsTo(ArchiveMessage::class, 'message_id');
    }

    /**
     * 关联录音文件
     */
    public function audioFile(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'file_audio_id');
    }

    /**
     * 获取生成状态名称
     */
    public static function getSolutionsStatusName(int $status): string
    {
        return match ($status) {
            self::SOLUTIONS_STATUS_PENDING => '未生成',
            self::SOLUTIONS_STATUS_GENERATING => '生成中',
            self::SOLUTIONS_STATUS_COMPLETED => '已完成',
            default => '未知状态',
        };
    }

    /**
     * 获取咨询状态名称
     */
    public static function getStatusName(int $status): string
    {
        return match ($status) {
            self::STATUS_IN_PROGRESS => '咨询中',
            self::STATUS_COMPLETED => '咨询完成',
            default => '未知状态',
        };
    }
}
