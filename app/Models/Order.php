<?php

namespace App\Models;

use App\Structs\Package;
use Illuminate\Database\Eloquent\Model;

/**
 * 订单模型
 *
 * @property int $id
 * @property int|null $mch_id 支付商户号
 * @property string|null $out_trade_no 订单号
 * @property int $user_id 用户 ID
 * @property int $goods_type 商品类型
 * @property int|null $goods_id 商品编号
 * @property array|null $goods_data 商品购买信息
 * @property float|null $order_price 订单金额
 * @property float|null $discount_price 优惠金额
 * @property array|null $discount_data 优惠详细
 * @property float|null $freight_price 运费
 * @property float|null $buyer_pay_price 买家支付金额
 * @property float|null $refund_price 退款金额
 * @property array|null $refund_data 退款详细
 * @property string|null $detail 订单详细
 * @property int|null $status 状态
 * @property int|null $coupon_id 优惠券 ID
 * @property int|null $channel 支付渠道
 * @property float|null $channel_handling_fee 支付渠道手续费
 * @property string|null $channel_order_id 支付渠道订单号
 * @property string|null $channel_trade_no 支付渠道交易号
 * @property string|null $channel_payway 支付方式编码
 * @property string|null $channel_payway_name 支付方式名称
 * @property string|null $channel_sub_payway 支付子方式
 * @property string|null $channel_order_status 支付渠道订单状态
 * @property array|null $channel_data 支付渠道数据
 * @property float|null $channel_payment 支付渠道入账金额
 * @property int|null $pay_type 支付方式
 * @property \Illuminate\Support\Carbon|null $pay_date 付款日期
 * @property \Illuminate\Support\Carbon|null $posted_date 发货日期
 * @property \Illuminate\Support\Carbon|null $received_date 收货日期
 * @property \Illuminate\Support\Carbon|null $payport_gained_date 支付渠道入账日期
 * @property \Illuminate\Support\Carbon|null $refunded_at 退款日期
 * @property \Illuminate\Support\Carbon|null $expired_at 订单过期时间
 * @property \Illuminate\Support\Carbon|null $created_at 创建日期
 * @property \Illuminate\Support\Carbon|null $updated_at 订单更新日期
 */
class Order extends Model
{
    /**
     * 可批量赋值的属性
     *
     * @var array
     */
    protected $fillable = [
        'mch_id',
        'out_trade_no',
        'user_id',
        'goods_type',
        'goods_id',
        'goods_data',
        'order_price',
        'discount_price',
        'discount_data',
        'freight_price',
        'buyer_pay_price',
        'refund_price',
        'refund_data',
        'detail',
        'status',
        'coupon_id',
        'channel',
        'channel_handling_fee',
        'channel_order_id',
        'channel_trade_no',
        'channel_payway',
        'channel_payway_name',
        'channel_sub_payway',
        'channel_order_status',
        'channel_data',
        'channel_payment',
        'pay_type',
        'pay_date',
        'posted_date',
        'received_date',
        'payport_gained_date',
        'refunded_at',
        'expired_at',
    ];

    /**
     * 获取应转换的属性
     */
    protected function casts(): array
    {
        return [
            'goods_data' => 'array',
            'refund_data' => 'array',
            'channel_data' => 'array',
            'discount_data' => 'array',
            'pay_date' => 'datetime',
            'posted_date' => 'datetime',
            'received_date' => 'datetime',
            'payport_gained_date' => 'datetime',
            'expired_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    /**
     * 默认属性值
     *
     * @var array
     */
    protected $attributes = [
        'goods_data' => '[]',
        'refund_data' => '[]',
        'channel_data' => '[]',
        'discount_data' => '[]',
    ];

    // ==================== 商品类型常量 ====================

    /** @var int 商城订单 */
    const goods_shop = 1;

    /** @var int 余额充值 */
    const goods_workflow = 2;


    /**
     * 商品类型列表（订单模块）
     */
    const GoodsList = [
        self::goods_shop => [
            'name' => '商城订单',
            'class' => '\App\Services\Order\Events\shop',
        ],
        self::goods_workflow => [
            'name' => '余额充值',
            'class' => '\App\Services\Order\Events\workflow',
        ],
    ];

    // ==================== 订单状态常量 ====================

    /** @var int 未知状态 */
    const status_Error = -2;

    /** @var int 交易关闭 */
    const status_TRADE_CLOSED = -1;

    /** @var int 等待买家付款 */
    const status_WAIT_BUYER_PAY = 0;

    /** @var int 买家已付款，等待卖家发货 */
    const status_WAIT_SELLER_SEND_GOODS = 1;

    /** @var int 卖家已发货，等待买家确认收货 */
    const status_WAIT_BUYER_CONFIRM_GOODS = 2;

    /** @var int 交易成功 */
    const status_FINISHED = 3;

    /** @var int 订单已退款 */
    const status_Refund = -3;

    /**
     * 订单状态列表
     */
    const statusList = [
        self::status_WAIT_BUYER_PAY => '等待买家付款',
        self::status_WAIT_SELLER_SEND_GOODS => '买家已付款，等待卖家发货',
        self::status_WAIT_BUYER_CONFIRM_GOODS => '卖家已发货，等待买家确认收货',
        self::status_FINISHED => '交易完成',
        self::status_TRADE_CLOSED => '交易关闭',
        self::status_Error => '未知状态',
        self::status_Refund => '订单已退款',
    ];

    // ==================== 支付渠道常量 ====================

    /** @var int 微信支付 */
    const Channel_weixin = 1;

    /** @var int 钱包余额 */
    const Channel_wallet = 2;

    /** @var int 支付宝 */
    const Channel_alipay = 3;

    /** @var int 收钱吧聚合支付 */
    const Channel_shouqianba = 4;

    /**
     * 支付渠道列表
     */
    const Channel_List = [
        self::Channel_weixin => '微信支付',
        self::Channel_wallet => '钱包余额',
        self::Channel_alipay => '支付宝',
        self::Channel_shouqianba => '收钱吧聚合支付',
    ];

    // ==================== 支付方式常量 ====================

    /**
     * 支付方式设置
     */
    const pay_type = [
        1 => [
            'name' => '微信扫码',
            'class' => '\App\Services\Payment\PayType_weixin_qrcode',
        ],
        2 => [
            'name' => '支付宝',
            'class' => '\App\Services\Payment\PayType_alipay',
        ],
        3 => [
            'name' => '钱包余额',
            'class' => '\App\Services\Payment\PayType_wallet',
        ],
    ];

    /**
     * 关联商户
     */
    public function merchant()
    {
        return $this->belongsTo(OrderMerchant::class, 'mch_id');
    }

    /**
     * 关联用户
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * 关联优惠券
     */
    public function coupon()
    {
        return $this->belongsTo(OrderCoupon::class, 'coupon_id');
    }

    /**
     * 创建订单资金流水
     *
     * @param  string  $type  交易类型
     * @param  array  $data  交易数据
     * @param  float  $price  交易金额
     * @param  \Carbon\Carbon  $transaction_at  交易时间
     */
    public function transaction(string $type, array|Package $data, float $price, \Carbon\Carbon $transaction_at): OrderTransaction
    {
        $new = new OrderTransaction;
        $new->order_id = $this->id;
        $new->type = $type;
        $new->data = is_object($data) ? $data->getPackage() : $data;
        $new->price = $price;
        $new->transaction_at = $transaction_at;
        $new->save();

        return $new;
    }
}
