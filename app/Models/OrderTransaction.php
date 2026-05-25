<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 订单交易流水模型
 *
 * @property int $id
 * @property int $order_id 订单 ID
 * @property string $type 交易类型
 * @property array $data 交易数据
 * @property float $price 交易金额
 * @property \Illuminate\Support\Carbon $transaction_at 交易时间
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class OrderTransaction extends Model
{
    /**
     * 可批量赋值的属性
     *
     * @var array
     */
    protected $fillable = [
        'order_id',
        'type',
        'data',
        'price',
        'transaction_at',
    ];

    /**
     * 获取应转换的属性
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'price' => 'decimal:2',
            'transaction_at' => 'datetime',
        ];
    }

    /**
     * 交易类型常量
     */
    const TYPE_pay = 'pay';

    const TYPE_refund = 'refund';

    const TYPE_agency_sharing = 'agent_share';

    /**
     * 交易类型列表
     */
    const TYPE_LIST = [
        self::TYPE_pay => '支付',
        self::TYPE_refund => '退款',
        self::TYPE_agency_sharing => '代理分成',
    ];

    /**
     * 关联订单
     */
    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
