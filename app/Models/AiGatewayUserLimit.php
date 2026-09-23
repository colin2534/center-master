<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiGatewayUserLimit extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'balance',
        'monthly_quota',
        'daily_limit',
        'monthly_limit',
        'daily_image_limit',
        'monthly_image_limit',
        'allowed_models',
        'xhs_assistant_expires_at',
        'goofish_assistant_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:4',
            'monthly_quota' => 'decimal:4',
            'allowed_models' => 'array',
            'xhs_assistant_expires_at' => 'datetime',
            'goofish_assistant_expires_at' => 'datetime',
        ];
    }

    public static function ensureForUser(int $userId): self
    {
        return self::firstOrCreate(
            ['user_id' => $userId],
            [
                'status' => 'active',
                'balance' => config('ai_gateway.default_balance', 1000),
                'daily_limit' => config('ai_gateway.default_daily_limit', 500),
                'monthly_limit' => config('ai_gateway.default_monthly_limit', 10000),
                'daily_image_limit' => config('ai_gateway.default_daily_image_limit', 0),
                'monthly_image_limit' => config('ai_gateway.default_monthly_image_limit', 0),
            ]
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
