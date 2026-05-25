<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * 支付类型基类
 */
abstract class PayType
{
    /**
     * 生成支付接口调用数据
     *
     * @param Request $request 请求对象
     * @param array $req 请求参数
     * @param User|null $user 用户信息
     * @param Order $order 订单信息
     * @param array $detail 订单详细信息
     * @return array 支付参数
     */
    abstract public static function payStart(
        Request $request,
        array $req,
        ?User $user,
        Order $order,
        array $detail
    ): array;
}
