<?php

namespace App\Services\Payment;

use App\Exceptions\RunException;
use App\Models\Order;
use App\Models\User;
use App\Models\UserTransaction;
use App\Services\OrderAction;
use App\Services\UserActions;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * 钱包余额支付
 */
class PayType_wallet extends PayType
{
    /**
     * 发起钱包支付
     *
     * @param Request $request 请求对象
     * @param array $req 请求参数
     * @param User|null $user 用户信息
     * @param Order $order 订单信息
     * @param array $detail 订单详细信息
     * @return array 支付参数
     *
     */
    public static function payStart(
        Request   $request,
        array     $req,
        ?User $user,
        Order     $order,
        array     $detail
    ): array {
        if (!$user) throw new RunException('未登录无法使用钱包');

        $userActions = new UserActions();
        // 扣款
        $walletTransaction = $userActions->walletChange(
            point_type: 'balance',
            user_id: $user->id,
            type: false, // 扣除余额
            price: $detail['buyer_need_pay_price'],
            detail: '订单支付扣款',
            order_id: $order->id,
            transaction_type: UserTransaction::TransactionType_Order,
            transaction_data: [],
            transaction_at: Carbon::now()
        );

        // 更新订单状态
        $order->buyer_pay_price = $detail['buyer_need_pay_price'];
        $order->channel_order_id = (string) $walletTransaction->id;
        $order->channel = Order::Channel_wallet;
        $order->pay_type = 3; // 钱包支付

        // 标记订单已支付
        OrderAction::toPayed($order);

        return [ ];
    }
}
