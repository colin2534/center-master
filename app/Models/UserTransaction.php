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

    protected function casts(): array
    {
        return [
            'type' => 'boolean',
            'price' => 'decimal:4',
            'transaction_data' => 'array',
            'transaction_at' => 'datetime',
        ];
    }

    public const TransactionType_AgentSharing = 1;
    public const TransactionType_Order = 2;
    public const TransactionType_cashout = 4;
    public const TransactionType_workflow = 5;
    public const TransactionType_SystemGift = 6;
    public const TransactionType_AiGateway = 7;
    public const TransactionType_Voice = 8;
    public const TransactionType_ContentMaterial = 9;
    public const TransactionType_ReferralReward = 10;
    public const TransactionType_XhsAssistantSubscription = 11;
    public const TransactionType_GoofishAssistantSubscription = 12;
    public const TransactionType_GoofishAssistantImageEdit = 13;

    public const TransactionType_List = [
        self::TransactionType_AgentSharing => '代理商分成',
        self::TransactionType_Order => '订单支付',
        self::TransactionType_cashout => '余额提现',
        self::TransactionType_workflow => '工作流消耗',
        self::TransactionType_SystemGift => '系统赠送',
        self::TransactionType_AiGateway => 'AI中转扣费',
        self::TransactionType_Voice => '语音生成扣费',
        self::TransactionType_ContentMaterial => '素材中心扣费',
        self::TransactionType_ReferralReward => '推荐奖励',
        self::TransactionType_XhsAssistantSubscription => '小红书助手会员',
        self::TransactionType_GoofishAssistantSubscription => '闲鱼助手会员',
        self::TransactionType_GoofishAssistantImageEdit => '闲鱼助手图片二创',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
