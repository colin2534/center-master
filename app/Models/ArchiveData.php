<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchiveData extends Model
{
    // 资料类型常量
    const TYPE_CUSTOM = 1;
    const TYPE_Report_ANPS = 2;
    const TYPE_Report_ASCP = 3;
    const TYPE_PARENT_EFFECTIVENESS = 4;

    protected $fillable = [
        'archive_id',
        'type',
        'name',
        'text',
        'custom_prompt',
        'expired',
    ];

    protected $casts = [
        'expired' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'ext_data' => 'json',
    ];
    protected $attributes = [
        'ext_data' => '[]',
    ];

    const All_Types = [
        self::TYPE_CUSTOM => '自定义资料',
        self::TYPE_Report_ANPS => '青少年学习能力测评报告',
        self::TYPE_Report_ASCP => '青少年生涯发展综合素质测评',
        self::TYPE_PARENT_EFFECTIVENESS => '父母效能测评数据',
    ];

    /**
     * 关联档案
     */
    public function archive(): BelongsTo
    {
        return $this->belongsTo(Archive::class, 'archive_id');
    }

    /**
     * 获取资料类型名称
     */
    public static function getTypeName(int $type): string
    {
        return self::All_Types[$type];
    }
}
