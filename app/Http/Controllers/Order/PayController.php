<?php

namespace App\Http\Controllers\Order;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderCoupon;
use App\Models\User;
use App\Models\UserWallet;
use App\Services\OrderAction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayController extends Controller
{
    /**
     * 获取订单支付信息/发起支付
     *
     * @param  Request  $request  请求对象
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $req = $request->only(['order_id', 'action', 'pay_type', 'coupon']);

        if (! isset($req['order_id']) || ! is_numeric($req['order_id'])) {
            return $this->error('订单号错误');
        }

        if (isset($req['pay_type']) && $req['pay_type'] && ! isset(Order::pay_type[$req['pay_type']])) {
            return $this->error('支付方式错误');
        }

        if (!empty($req['coupon']) && mb_strlen($req['coupon']) < 11) {
            return $this->error('优惠券错误');
        }

        try {
            return DB::transaction(function () use ($request, $req) {
                $now = Carbon::now();
                $orderId = (int) $req['order_id'];

                // 查询订单并加锁
                $order = Order::query()
                    ->where('id', $orderId)
                    ->lockForUpdate()
                    ->first();

                if (! $order) {
                    throw new RunException('未查询到订单信息');
                }

                // 检查订单是否过期
                if ($order->expired_at && $order->expired_at->isBefore($now)) {
                    throw new RunException('订单已超时失效，无法支付');
                }

                // 检查订单状态
                if ($order->status != Order::status_WAIT_BUYER_PAY) {
                    throw new RunException('该订单无需支付');
                }

                // 构建返回数据
                $return = [
                    'order' => [
                        'id' => $order->id,
                        'out_trade_no' => $order->out_trade_no,
                        'order_price' => (float) $order->order_price,
                        'discount_price' => (float) $order->discount_price,
                        'freight_price' => (float) $order->freight_price,
                        'detail' => $order->detail,
                        'status' => $order->status,
                        'created_at' => $order->created_at->format(DATE_W3C),
                        'expired_at' => $order->expired_at?->format(DATE_W3C),
                    ],
                    'buyer_need_pay_price' => 0,
                    'user_wallet' => 0,
                    'coupon' => [
                        'id' => 0,
                        'code' => '',
                        'note' => '',
                        'voucher_price' => 0,
                        'used' => false,
                    ],
                    'next_action' => '',
                    'pay_action' => [
                        'pay_type' => 0,
                        'data' => [],
                    ],
                ];

                // 查询用户钱包余额
                $user = null;
                if ($order->user_id) {
                    $user = User::find($order->user_id);
                } else {
                    $user = $request->user('web');
                }
                $return['user_wallet'] = (float) ($user->wallet?->balance ?? 0);

                // 处理优惠券
                $coupon = null;
                if ($order->coupon_id) {
                    // 订单已绑定优惠券
                    $coupon = OrderCoupon::find($order->coupon_id);
                    if (! $coupon) {
                        throw new RunException('订单异常，请联系客服');
                    }
                    $return['coupon']['used'] = true;
                } elseif (isset($req['coupon']) && $req['coupon']) {
                    $coupon = OrderCoupon::findByCouponCode($req['coupon']);
                    if (!$coupon) {
                        throw new RunException('优惠券错误');
                    }
                    // 检查优惠券是否可用
                    $coupon->useCheck($order);
                }

                // 计算优惠券抵扣金额
                if ($coupon) {
                    $return['coupon']['id'] = $coupon->id;
                    $return['coupon']['code'] = $coupon->getCouponCode();
                    $return['coupon']['note'] = $coupon->note;

                    switch ($coupon->type) {
                        case OrderCoupon::TYPE_Voucher:
                            $return['coupon']['voucher_price'] = (float) $coupon->voucher_price;
                            break;
                        case OrderCoupon::TYPE_Coupon:
                            $return['coupon']['voucher_price'] = (float) bcmul(
                                bcsub((string) $return['order']['order_price'], (string) $return['order']['discount_price'], 2),
                                (string) $coupon->coupon_ratio,
                                2
                            );
                            break;
                        case OrderCoupon::TYPE_Exchange:
                            $return['coupon']['voucher_price'] = (float) bcsub(
                                (string) $return['order']['order_price'],
                                (string) $return['order']['discount_price'],
                                2
                            );
                            break;
                    }
                }

                // 计算应付金额
                $return['buyer_need_pay_price'] = (float) bcsub(
                    (string) $return['order']['order_price'],
                    bcadd((string) $return['order']['discount_price'], (string) $return['coupon']['voucher_price'], 2),
                    2
                );

                if ($return['buyer_need_pay_price'] < 0) {
                    $return['buyer_need_pay_price'] = 0;
                }

                // 发起支付
                if (isset($req['action']) && $req['action'] === 'pay_start') {
                    // 使用优惠券
                    if ($coupon && ! $order->coupon_id) {
                        $coupon->nowUsed($order->user_id);
                        $order->coupon_id = $coupon->id;
                        $order->save();
                        $return['coupon']['used'] = true;
                    }
                    // 调用支付插件，如果应付款为0，直接完成支付
                    if ($return['buyer_need_pay_price'] > 0) {
                        // 获取支付插件数据
                        $return['pay_action']['data'] = call_user_func_array([Order::pay_type[$req['pay_type']]['class'], 'payStart'], [
                            'request' => $request,
                            'req' => $req,
                            'user' => $user,
                            'order' => $order,
                            'detail' => $return,
                        ]);
                        $return['pay_action']['pay_type'] = $req['pay_type'];
                    } else {
                        // 应付金额为 0，直接完成支付
                        $order->buyer_pay_price = 0;
                        OrderAction::toPayed($order);
                    }

                    $return['next_action'] = 'pay_start';

                    // 检查订单状态（某些支付方式可能直接完成）
                    if (in_array($order->status, [
                        Order::status_WAIT_SELLER_SEND_GOODS,
                        Order::status_WAIT_BUYER_CONFIRM_GOODS,
                        Order::status_FINISHED,
                    ])) {
                        $return['order']['status'] = $order->status;
                        $return['order']['pay_date'] = $order->pay_date?->format(DATE_W3C);
                        $return['order']['buyer_pay_price'] = (float) $order->buyer_pay_price;
                    }
                }

                return $this->success($return);
            });
        } catch (RunException $e) {
            return $this->error($e->getMessage());
        }
    }

    /**
     * 检查订单支付状态
     *
     * @param  Request  $request  请求对象
     * @param  int  $orderId  订单 ID
     * @return \Illuminate\Http\JsonResponse
     */
    public function check(Request $request, int $orderId)
    {
        $order = Order::find($orderId);
        if (! $order) {
            return $this->error('订单不存在');
        }

        return $this->success(['status' => $order->status]);
    }
}
