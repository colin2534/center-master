<?php

namespace App\Models;

use App\Exceptions\RunException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * 订单优惠券模型
 *
 * @property int $id
 * @property string $code 优惠券验证码
 * @property int $type 券类型
 * @property float|null $voucher_price 抵扣金额
 * @property float|null $coupon_ratio 折扣比例
 * @property int|null $create_at_admin_id 创建管理员 ID
 * @property int|null $user_id 绑定用户
 * @property int|null $goods_type 适用商品类型
 * @property int $goods_id 适用商品 ID（0 表示对该类型所有商品生效）
 * @property int $use_type 使用类型
 * @property int $use_count 可使用次数
 * @property int $used_count 已使用次数
 * @property int $status 状态
 * @property string|null $note 使用说明
 * @property \Illuminate\Support\Carbon|null $expired_at 过期时间
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class OrderCoupon extends Model
{
    /**
     * 可批量赋值的属性
     *
     * @var array
     */
    protected $fillable = [
        'code',
        'type',
        'voucher_price',
        'coupon_ratio',
        'create_at_admin_id',
        'user_id',
        'goods_type',
        'goods_id',
        'use_type',
        'use_count',
        'used_count',
        'status',
        'note',
        'expired_at',
    ];

    /**
     * 获取应转换的属性
     */
    protected function casts(): array
    {
        return [
            'type' => 'integer',
            'goods_type' => 'integer',
            'goods_id' => 'integer',
            'use_type' => 'integer',
            'use_count' => 'integer',
            'used_count' => 'integer',
            'status' => 'integer',
            'expired_at' => 'datetime',
        ];
    }

    // ==================== 优惠券类型常量 ====================

    /** @var int 抵扣券 - 抵扣固定金额 */
    const TYPE_Voucher = 1;

    /** @var int 折扣券 - 按比例抵扣 */
    const TYPE_Coupon = 2;

    /** @var int 兑换券 - 免费兑换商品 */
    const TYPE_Exchange = 3;

    /**
     * 优惠券类型列表
     */
    const TypeList = [
        self::TYPE_Voucher => '抵扣券',
        self::TYPE_Coupon => '折扣券',
        self::TYPE_Exchange => '兑换券',
    ];

    // ==================== 使用类型常量 ====================

    /** @var int 一次性使用 */
    const USETYPE_Single = 1;

    /** @var int 多次使用（有限次数） */
    const USETYPE_Limited = 2;

    /** @var int 无限次使用 */
    const USETYPE_unlimited = 3;

    /**
     * 使用类型列表
     */
    const UseTypeList = [
        self::USETYPE_Single => '一次性使用',
        self::USETYPE_Limited => '多次使用',
        self::USETYPE_unlimited => '无限次使用',
    ];

    // ==================== 状态常量 ====================

    /** @var int 禁用 */
    const STATUS_DISABLED = 0;

    /** @var int 启用 */
    const STATUS_ENABLED = 1;

    /**
     * 状态列表
     */
    const StatusList = [
        self::STATUS_DISABLED => '禁用',
        self::STATUS_ENABLED => '启用',
    ];

    /**
     * 获取完整优惠券码
     * 格式：10 位验证码 + ID 的 36 进制表示
     */
    public function getCouponCode(): string
    {
        return $this->code.strtoupper(base_convert((string) $this->id, 10, 36));
    }

    /**
     * 根据优惠券码查找优惠券
     *
     * @param  string  $couponCode  完整优惠券码
     */
    public static function findByCouponCode(string $couponCode): ?self
    {
        if (strlen($couponCode) < 11) {
            return null;
        }

        $code = substr($couponCode, 0, 10);
        $idStr = substr($couponCode, 10);
        $id = base_convert($idStr, 36, 10);

        $coupon = self::find($id);
        if ($coupon && $coupon->code === $code) {
            return $coupon;
        }

        return null;
    }

    /**
     * 检查优惠券是否可用
     *
     * @param  Order|null  $order  订单（可选）
     *
     * @throws RunException
     */
    public function useCheck(Order $order): void
    {
        // 绑定用户检查
        if ($this->user_id && $this->user_id !== $order->user_id) {
            throw new RunException('你无法使用该优惠券');
        }

        // 过期检查
        if ($this->expired_at && Carbon::now()->isAfter($this->expired_at)) {
            throw new RunException('优惠券已过期');
        }

        // 使用次数检查
        switch ($this->use_type) {
            case self::USETYPE_Single:
                if ($this->used_count !== 0) {
                    throw new RunException('优惠券已被使用');
                }
                break;
            case self::USETYPE_Limited:
                if ($this->used_count >= $this->use_count) {
                    throw new RunException('优惠券已达最大使用次数');
                }
                break;
            case self::USETYPE_unlimited:
                // 无需检测
                break;
        }

        // 折扣券比例检查
        if ($this->type == self::TYPE_Coupon && $this->coupon_ratio >= 1) {
            throw new RunException('优惠券设置错误');
        }

        // 调用商品类型的事件类进行额外检查
        if (isset(Order::GoodsList[$order->goods_type]['class'])) {
            $eventClass = Order::GoodsList[$order->goods_type]['class'];
            if (method_exists($eventClass, 'couponUseCheck')) {
                $result = call_user_func_array([$eventClass, 'couponUseCheck'], [
                    'order' => $order,
                    'coupon' => $this,
                ]);
                if (! $result) {
                    throw new RunException('该优惠券不适用于此商品');
                }
            }
        }
    }

    /**
     * 标记优惠券已使用
     */
    public function nowUsed(int $user_id): void
    {
        switch ($this->use_type) {
            case self::USETYPE_Single:
                $this->user_id = $user_id;
                $this->used_count = 1;
                break;
            case self::USETYPE_Limited:
                $this->used_count = $this->used_count + 1;
                break;
            case self::USETYPE_unlimited:
                $this->used_count = $this->used_count + 1;
                break;
        }
        $this->save();
    }

    /**
     * 创建优惠券
     *
     * @param  User|null  $user  是否绑定用户
     * @param  int  $goods_type  商品类型
     * @param  int  $goods_id  商品id
     * @param  int  $type  券类型
     * @param  float  $voucher_price  抵扣金额
     * @param  float  $coupon_ratio  抵扣百分比，传递小数点
     * @param  int  $use_type  使用类型
     * @param  int  $use_count  可使用次数
     * @param  Carbon|null  $expired_at  过期时间
     *
     * @throws RunException
     */
    public static function create(
        int $count,
        ?User $user,
        int $goods_type,
        int $goods_id,
        int $type,
        float $voucher_price = 0,
        float $coupon_ratio = 0,
        int $use_type = self::USETYPE_Single,
        int $use_count = 0,
        ?Carbon $expired_at = null
    ): array {
        // 商品类型检查
        if (! isset(Order::GoodsList[$goods_type])) {
            throw new RunException('商品类型错误');
        }
        // 券类型检查
        if (! isset(self::TypeList[$type])) {
            throw new RunException('券类型错误');
        }
        if ($type == self::TYPE_Voucher && ! $voucher_price) {
            throw new RunException('抵扣金额不能小于等于零');
        }
        if ($type == self::TYPE_Coupon) {
            if (! $coupon_ratio) {
                throw new RunException('抵扣比例不能小于等于零');
            } elseif ($coupon_ratio >= 1) {
                throw new RunException('抵扣比例不能大于等于1');
            }
        }
        // 使用方式检查
        if (! isset(self::UseTypeList[$use_type])) {
            throw new RunException('使用类型错误');
        }
        if ($use_type == self::USETYPE_Limited && ! $use_count) {
            throw new RunException('请填写使用次数');
        }

        $return = [];
        for ($i = 0; $i < $count; $i++) {
            $new = new self;
            $new->type = $type;
            $new->code = self::randstr(10);
            if ($type == self::TYPE_Voucher) {
                $new->voucher_price = $voucher_price;
            } elseif ($type == self::TYPE_Coupon) {
                $new->coupon_ratio = $coupon_ratio;
            }
            if ($user) {
                $new->user_id = $user->id;
            }
            $new->goods_type = $goods_type;
            $new->goods_id = $goods_id;
            $new->use_type = $use_type;
            if ($use_count) $new->use_count = $use_count;
            if ($expired_at) {
                $new->expired_at = $expired_at;
            }
            $new->save();
            $return[] = [
                $new->id,
                $new->code.strtoupper(base_convert($new->id, 10, 36)),
            ];
        }

        return $return;
    }
    public static function randstr($len=6)
    {
        $arrstr = str_split('ABCDEFGHJKLMNPQRSTUVWXYZ23456789',1);
        $str = '';
        for ($i=0; $i< $len; $i++) $str .= $arrstr[mt_rand(0,31)];
        return $str;
    }
}
