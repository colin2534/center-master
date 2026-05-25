<?php

namespace App\Services\Order\Events;

use App\Models\Order;
use App\Models\OrderCoupon;
use App\Services\CommonQuery;

/**
 * 订单事件 Trait
 */
trait Event
{
    /**
     * 订单支付完成后触发的事件，本操作还在事务内，原则上不得抛出异常
     *
     * @param  Order  $order  订单
     */
    abstract public static function orderPayed(Order $order): void;

    /**
     * 订单完成后调用
     *
     * @param  Order  $order  订单
     */
    public static function orderFinished(Order $order): void
    {
        // 默认空实现
    }

    /**
     * 订单发货后调用
     *
     * @param  Order  $order  订单
     */
    public static function toSended(Order $order): void
    {
        // 默认空实现
    }

    /**
     * 订单到期关闭后调用
     *
     * @param  Order  $order  订单
     */
    public static function orderClosed(Order $order): void
    {
        // 默认空实现
    }

    /**
     * 检测优惠券是否可用
     *
     * @param  Order  $order  订单
     * @param  OrderCoupon  $coupon  优惠券
     * @return bool 是否可用
     */
    public static function couponUseCheck(Order $order, OrderCoupon $coupon): bool
    {
        if ($order->goods_type == $coupon->goods_type && $order->goods_id == $coupon->goods_id) {
            return true;
        }

        return false;
    }

    /**
     * 将商品数据转换格式。
     * action_type=user_list 用户端展示列表。
     * action_type=user_detail 用户端展示详细。
     * action_type=admin_list 管理端展示列表。
     * action_type=admin_detail 管理端展示详细。
     * @param array $goods_data
     * @param string $action_type
     * @param CommonQuery|null $query 带内部缓存的快速查询工具
     * @return array
     */
    public static function GoodsDataTransform(array $goods_data, string $action_type='user_list', ?CommonQuery $query=null): array {
        return $goods_data;
    }
}
