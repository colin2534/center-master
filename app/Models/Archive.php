<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Archive extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'count',
        'counseling_id',
        'data',
        'analyze_id',
        'message_id',
        'message_history',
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
     * 关联用户
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * 关联档案资料
     */
    public function datas(): HasMany
    {
        return $this->hasMany(ArchiveData::class, 'archive_id');
    }

    /**
     * 关联咨询记录
     */
    public function analyzes(): HasMany
    {
        return $this->hasMany(ArchiveAnalyze::class, 'archive_id');
    }

    /**
     * 关联AI对话记录
     */
    public function message(): HasMany
    {
        return $this->hasMany(ArchiveMessage::class, 'archive_id');
    }

    /**
     * 关联当前咨询
     */
    public function currentAnalyze(): BelongsTo
    {
        return $this->belongsTo(ArchiveAnalyze::class, 'analyze_id');
    }

    /**
     * 关联当前AI对话
     */
    public function currentMessage(): BelongsTo
    {
        return $this->belongsTo(ArchiveMessage::class, 'message_id');
    }
}
