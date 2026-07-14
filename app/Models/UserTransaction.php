<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 用户交易流水模型
 *
 * @property int $id
 * @property int $user_id 用户 ID
 * @property bool $type 交易类型：true=收入，false=支出
 * @property float $price 交易金额
 * @property int|null $order_id 系统订单号
 * @property string $detail 交易描述
 * @property array $transaction_data 交易数据
 * @property int $transaction_type 交易类型
 * @property \Illuminate\Support\Carbon $transaction_at 交易日期
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class UserTransaction extends Model
{
    /**
     * 可批量赋值的属性
     *
     * @var array
     */
    protected $fillable = [
        'user_id',
        'point_type',
        'type',
        'price',
        'order_id',
        'detail',
        'transaction_data',
        'transaction_type',
        'transaction_at',
    ];

    /**
     * 获取应转换的属性
     */
    protected function casts(): array
    {
        return [
            'type' => 'boolean',
            'price' => 'decimal:4',
            'transaction_data' => 'array',
            'transaction_at' => 'datetime',
        ];
    }

    // ==================== 交易类型常量 ====================

    /** @var int 代理商分成 */
    const TransactionType_AgentSharing = 1;

    /** @var int 订单支付 */
    const TransactionType_Order = 2;

    /** @var int 余额提现 */
    const TransactionType_cashout = 4;
    /** @var int 工作流消耗 */
    const TransactionType_workflow = 5;
    /** @var int 系统赠送 */
    const TransactionType_SystemGift = 6;

    /** @var int AI中转扣费 */
    const TransactionType_AiGateway = 7;

    /** @var int 语音生成扣费 */
    const TransactionType_Voice = 8;

    /** @var int 素材中心扣费 */
    const TransactionType_ContentMaterial = 9;

    /**
     * 交易类型列表
     */
    const TransactionType_List = [
        self::TransactionType_AgentSharing => '代理商分成',
        self::TransactionType_Order => '订单支付',
        self::TransactionType_cashout => '余额提现',
        self::TransactionType_workflow => '工作流消耗',
        self::TransactionType_SystemGift => '系统赠送',
        self::TransactionType_AiGateway => 'AI中转扣费',
        self::TransactionType_Voice => '语音生成扣费',
        self::TransactionType_ContentMaterial => '素材中心扣费',
    ];

    /**
     * 关联用户
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * 关联订单
     */
    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
