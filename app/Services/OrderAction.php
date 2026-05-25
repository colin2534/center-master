<?php

namespace App\Services;

use App\Exceptions\RunException;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\User;
use App\Models\UserTransaction;
use Carbon\Carbon;

class OrderAction
{
    /**
     * 事务内执行<br>
     * 将订单标记为已支付完成，同时触发订单支付完成事件<br>
     * 触发事件前会执行一次保存
     */
    public static function toPayed(Order $order): void
    {
        $order->pay_date = Carbon::now();
        $order->status = Order::status_WAIT_SELLER_SEND_GOODS;
        $order->save();

        if (isset(Order::GoodsList[$order->goods_type]['class'])) {
            $eventClass = Order::GoodsList[$order->goods_type]['class'];
            if (method_exists($eventClass, 'orderPayed')) {
                call_user_func_array([$eventClass, 'orderPayed'], [$order]);
            }
        }
    }

    /**
     * 事务内执行<br>
     * 将订单标记为已完成，同时触发订单完成事件<br>
     * 触发事件前会执行一次保存
     */
    public static function toFinished(Order $order): void
    {
        $order->received_date = Carbon::now();
        $order->status = Order::status_FINISHED;
        $order->save();

        if (isset(Order::GoodsList[$order->goods_type]['class'])) {
            $eventClass = Order::GoodsList[$order->goods_type]['class'];
            if (method_exists($eventClass, 'orderFinished')) {
                call_user_func_array([$eventClass, 'orderFinished'], [$order]);
            }
        }
    }

    public static function toSended(Order $order): void
    {
        $order->received_date = Carbon::now();
        $order->status = Order::status_WAIT_BUYER_CONFIRM_GOODS;
        $order->save();

        if (isset(Order::GoodsList[$order->goods_type]['class'])) {
            $eventClass = Order::GoodsList[$order->goods_type]['class'];
            if (method_exists($eventClass, 'toSended')) {
                call_user_func_array([$eventClass, 'toSended'], [$order]);
            }
        }
    }

    /**
     * 事务内执行<br>
     * 关闭订单<br>
     * 触发事件前会执行一次保存
     */
    public static function toClose(Order $order): void
    {
        $order->status = Order::status_TRADE_CLOSED;
        if (! $order->expired_at) {
            $order->expired_at = Carbon::now();
        }
        $order->save();

        if (isset(Order::GoodsList[$order->goods_type]['class'])) {
            $eventClass = Order::GoodsList[$order->goods_type]['class'];
            if (method_exists($eventClass, 'orderClosed')) {
                call_user_func_array([$eventClass, 'orderClosed'], [$order]);
            }
        }
    }

    /**
     * 创建支付订单
     *
     * @param  User  $user  用户账号
     * @param  float  $order_price  订单金额
     * @param  string  $detail  订单详细说明
     * @param  int  $goods_type  商品类型
     * @param  int  $goods_id  商品编号
     * @param  array  $goods_data  商品支付信息
     * @param  float  $freight_price  邮费
     * @param  Carbon|null  $expired_at  订单失效时间
     * @param  int  $mch_id  指定收款商户
     * @param  float  $discount_price  优惠金额
     * @param  array  $discount_data  优惠信息记录
     *
     * @throws RunException
     */
    public static function create(
        User $user,
        float $order_price,
        string $detail,
        int $goods_type,
        int $goods_id,
        array $goods_data = [],
        float $freight_price = 0,
        ?Carbon $expired_at = null,
        int $mch_id = 0,
        float $discount_price = 0,
        array $discount_data = []
    ): Order {
        if (! isset(Order::GoodsList[$goods_type])) {
            throw new RunException('未注册商品类型');
        }

        // 创建订单信息
        $new = new Order;
        $new->user_id = $user?->id ?? 0;
        $new->goods_type = $goods_type;
        $new->goods_id = $goods_id;
        $new->goods_data = $goods_data;
        $new->order_price = $order_price;
        $new->freight_price = $freight_price;
        $new->discount_price = $discount_price;
        $new->discount_data = $discount_data;
        $new->detail = $detail;
        if ($expired_at) {
            $new->expired_at = $expired_at;
        }
        if ($mch_id) {
            $new->mch_id = $mch_id;
        }
        $new->save();

        // 创建带前缀的订单号
        $orderPrefix = config('order.out_trade_no_prefix', 'ORD');
        $new->out_trade_no = $orderPrefix.date('YmdHis').'-'.$new->id;
        $new->save();

        return $new;
    }


    /**
     * **** 事务内执行 ****<br>
     * 将当前订单的部分金额分配给代理<br>
     * 订单处于完成状态才可以分成
     * @param Order $order 需要操作的订单，需要在事务内锁读取
     * @param float $price 分成金额
     * @param string $share_detail 分成详细文件
     * @param float $ratio 分成比例，仅拱记录参考，实际分成以金额为准
     * @return OrderTransaction|false
     */
    public static function  AgentShare(Order $order, float $price, $share_detail='', float $ratio=0): OrderTransaction | false
    {
        if (
            $order->status == Order::status_FINISHED // 订单已完成
            && $order->user_id // 属于用户订单
            && $order->buyer_pay_price >= 0.1 // 订单金额大于等于1毛钱
            && $price > 0 // 分成金额大于0
            && $price < $order->buyer_pay_price // 小于订单已付金额
        ) {
            try {
                if (!$share_detail) $share_detail = '销售分成，订单：'.$order->id;
                $date = Carbon::now();
                $share_data = new \App\Structs\OrderTransaction\AgentSharing();
                $user = User::query()->where('id', $order->user_id)->first();

                // 查询代理
                if (!$user->top_agent_id || $user->agent_lvl != 0)
                    return false; // 如果没有绑定代理，或者自己就是代理，不分成
                $u_q1 = User::query()->where('id', $user->top_agent_id)->first();
                if (!$u_q1) return false; // 绑定的代理无效
                if ($u_q1->agent_lvl == 2) { // 是二级代理
                    $share_data->lvl_2['user_id'] = $u_q1->id;
                    $share_data->lvl_2['ratio'] = $u_q1->agent_share_ratio;
                    $lvl_2_user = $u_q1;
                    // 读取一级
                    if (!$u_q1->top_agent_id) return false; // 二级未绑定一级，不分成
                    $u_q2 = User::query()->where('id', $u_q1->top_agent_id)->first();
                    if (!$u_q2) return false; // 绑定的一级代理无效
                    if ($u_q2->agent_lvl != 1) return false; // 为什么绑定的不是一级代理
                    $lvl_1_user = $u_q2;
                    $share_data->lvl_1['user_id'] = $u_q2->id;
                } else if ($u_q1->agent_lvl == 1) { // 一级代理
                    $lvl_1_user = $u_q1;
                    $share_data->lvl_1['user_id'] = $u_q1->id;
                } else { // 绑了各不知道是啥
                    return false;
                }

                // 计算应分成金额
                $share_data->all_price = $price;
                if ($share_data->lvl_2['user_id']) { // 有二级代理
                    $share_data->lvl_2['price'] = bcmul($price, $share_data->lvl_2['ratio'], 2); // 二级应分成金额
                    $share_data->lvl_1['price'] = bcsub($price, $share_data->lvl_2['price'], 2); // 一级应分成金额
                } else { // 没有二级，金额都是一级的
                    $share_data->lvl_1['price'] = $price;
                    $share_data->lvl_1['ratio'] = $ratio;
                }

                // 创建订单分成资金流
                $ord_transaction = $order->transaction(OrderTransaction::TYPE_agency_sharing, $share_data, $share_data->all_price, $date);
                // 一级代理钱包增加金额
                $share_data->order_transaction_id = $ord_transaction->id;
                $wallet_transaction_1 = $lvl_1_user->walletChange(
                    true,
                    $share_data->lvl_1['price'],
                    $share_detail,
                    $order->id,
                    UserTransaction::TransactionType_AgentSharing,
                    $share_data->getPackage(),
                    $date
                );
                $share_data->lvl_1['user_transaction_id'] = $wallet_transaction_1->id; // 记录入款流水id
                // 二级代理分成
                if ($share_data->lvl_2['user_id'] > 0) {
                    $wallet_transaction_2 = $lvl_2_user->walletChange(
                        true,
                        $share_data->lvl_2['price'],
                        $share_detail,
                        $order->id,
                        UserTransaction::TransactionType_AgentSharing,
                        $share_data->getPackage(),
                        $date
                    );
                    $share_data->lvl_2['user_transaction_id'] = $wallet_transaction_2->id; // 记录入款流水id
                }

                // 更新数据
                $wallet_transaction_1->transaction_data = $share_data->getPackage();
                $wallet_transaction_1->save();
                $ord_transaction->data = $share_data->getPackage();
                $ord_transaction->save();

                // 返回结果
                return $ord_transaction;
            } catch (RunException $e) {
                Log::create(Carbon::now(), self::class.'::AgentShare', $e->getMessage(), $e->getTraceAsString(), Log::channel_order, Log::level_error);
            }
        }
        return false;
    }
}
