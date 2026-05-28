<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use DateTimeInterface;

/**
 * 用户工作流模型类。
 */
class UserWorkflow extends Model
{
    protected $fillable = [
        'user_id',
        'type',
        'input_data',
        'execute_id',
        'status',
        'output_data',
        'is_fixed_fee',       // 加上这两个字段以防万一
        'fixed_fee_amount',
        'cost',
        'token_usage',
    ];

    protected function casts(): array
    {
        return [
            'input_data' => 'array',
            'output_data' => 'array',
            'cost' => 'decimal:4',
            'fixed_fee_amount' => 'decimal:4',
            'type' => 'string',           // 🚨 必须是 string！我们要存的是 'imageCreate'
            'status' => 'integer',
        ];
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        // 🚨 必须加上反斜杠，或者在顶部 use DateTime;
        return $date->format(DATE_W3C);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
