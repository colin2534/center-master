<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 用户钱包模型
 *
 * @property int $id 用户 ID（与 users 表 id 相同）
 * @property float|null $balance 正常余额
 * @property float|null $balance_locked 锁定金额
 * @property float|null $workflow_points 工作流可用积分
 * @property float|null $total_consumption 消费总金额
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class UserWallet extends Model
{
    /**
     * 表名
     */
    protected $table = 'user_wallets';

    /**
     * 可批量赋值的属性
     *
     * @var array
     */
    protected $fillable = [
        'id',
        'balance',
        'balance_locked',
        'workflow_points',
        'total_consumption',
    ];

    /**
     * 获取应转换的属性
     */
    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'balance_locked' => 'decimal:2',
            'workflow_points' => 'decimal:2',
            'total_consumption' => 'decimal:2',
        ];
    }

    /**
     * 关联用户
     */
    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'id');
    }

    /**
     * 关联用户交易流水
     */
    public function transactions(): \Illuminate\Database\Eloquent\Relations\HasMany|UserWallet
    {
        return $this->hasMany(UserTransaction::class, 'user_id');
    }
}
