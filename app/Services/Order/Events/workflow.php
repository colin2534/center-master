<?php

namespace App\Services\Order\Events;

use App\Models\Order;
use App\Models\OrderCoupon;
use App\Models\UserTransaction;
use App\Services\OrderAction;
use App\Services\ReferralService;
use App\Services\UserActions;
use Carbon\Carbon;

class workflow
{
    use Event;

    public static function orderPayed(Order $order): void
    {
        $goodsData = is_array($order->goods_data) ? $order->goods_data : [];
        $creditAmount = round((float) ($goodsData['balance'] ?? $goodsData['credit_amount'] ?? $order->order_price), 2);

        $ac = new UserActions;
        $ac->walletChange(
            point_type: 'balance',
            user_id: $order->user_id,
            type: true,
            price: $creditAmount,
            detail: '余额在线充值',
            order_id: $order->id,
            transaction_type: UserTransaction::TransactionType_Order,
            transaction_data: [
                'source' => $goodsData['source'] ?? 'recharge',
                'recharge_amount' => round((float) ($goodsData['recharge_amount'] ?? $order->order_price), 2),
                'credit_amount' => $creditAmount,
                'bonus_amount' => max(0, round($creditAmount - (float) $order->order_price, 2)),
            ],
            transaction_at: Carbon::now()
        );

        app(ReferralService::class)->rewardRecharge($order);

        OrderAction::toFinished($order);
    }

    public static function couponUseCheck(Order $order, OrderCoupon $coupon): bool
    {
        return $order->goods_type == $coupon->goods_type;
    }
}
