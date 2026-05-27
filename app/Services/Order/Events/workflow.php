<?php

namespace App\Services\Order\Events;

use App\Models\Order;
use App\Models\OrderCoupon;
use App\Models\UserTransaction;
use App\Services\OrderAction;
use App\Services\UserActions;
use Carbon\Carbon;

class workflow
{
    use Event;

    public static function orderPayed(Order $order): void
    {
        $ac = new UserActions;
        $ac->walletChange(
            point_type: 'balance',
            user_id: $order->user_id,
            type: true,
            price: $order->order_price,
            detail: '余额在线充值',
            order_id: $order->id,
            transaction_type: UserTransaction::TransactionType_Order,
            transaction_data: [],
            transaction_at: Carbon::now()
        );

        OrderAction::toFinished($order);
    }

    /**
     * {@inheritDoc}
     */
    public static function couponUseCheck(Order $order, OrderCoupon $coupon): bool
    {
        return $order->goods_type == $coupon->goods_type;
    }
}
