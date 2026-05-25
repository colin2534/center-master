<?php
namespace App\Services;

use App\Exceptions\RunException;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;

/**
 * 优惠券操作工具类
 */
class OrderCoupon
{
    /**
     * 创建优惠券
     * @param int $count
     * @param int $user_id 是否绑定用户
     * @param int $goods_type 商品类型
     * @param int $goods_id 商品id
     * @param int $type 券类型
     * @param float $voucher_price 抵扣金额
     * @param float $coupon_ratio 抵扣百分比，传递小数点
     * @param int $use_type 使用类型
     * @param int $use_count 可使用次数
     * @param Carbon|null $expired_at 过期时间
     * @return array
     * @throws RunException
     */
    public static function create(
        int $count,
        int $user_id,
        int $goods_type,
        int $goods_id,
        int $type,
        float $voucher_price=0,
        float $coupon_ratio=0,
        int $use_type=\App\Models\OrderCoupon::USETYPE_Single,
        int $use_count=0,
        Carbon|null $expired_at=null
    ): array {
        // 商品类型检查
        if (!isset(Order::GoodsList[$goods_type])) throw new RunException('商品类型错误');
        // 券类型检查
        if (!isset(\App\Models\OrderCoupon::TypeList[$type])) throw new RunException('券类型错误');
        if ($type == \App\Models\OrderCoupon::TYPE_Voucher && !$voucher_price) throw new RunException('抵扣金额不能小于等于零');
        if ($type == \App\Models\OrderCoupon::TYPE_Coupon) {
            if (!$coupon_ratio)
                throw new RunException('抵扣比例不能小于等于零');
            else if ($coupon_ratio >= 1)
                throw new RunException('抵扣比例不能大于等于1');
        }
        // 使用方式检查
        if (!isset(\App\Models\OrderCoupon::UseTypeList[$use_type])) throw new RunException('使用类型错误');
        if ($use_type == \App\Models\OrderCoupon::USETYPE_Limited && !$use_count)  throw new RunException('请填写使用次数');

        $return = [];
        for ($i = 0; $i < $count; $i++) {
            $new = new \App\Models\OrderCoupon();
            $new->type = $type;
            $new->code = self::randstr(10);
            if ($type == \App\Models\OrderCoupon::TYPE_Voucher)
                $new->voucher_price = $voucher_price;
            else if ($type == \App\Models\OrderCoupon::TYPE_Coupon)
                $new->coupon_ratio = $coupon_ratio;
            if ($user_id) $new->user_id = $user_id;
            $new->goods_type = $goods_type;
            $new->goods_id = $goods_id;
            $new->use_type = $use_type;
            if ($expired_at) $new->expired_at = $expired_at;
            $new->save();
            $return[] = [
                $new->id,
                $new->code . strtoupper(base_convert($new->id, 10, 36))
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
