<?php

namespace App\Services\Payment;

use App\Exceptions\RunException;
use App\Models\Order;
use App\Models\OrderMerchant;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * 支付宝支付（扫码支付）
 */
class PayType_alipay extends PayType
{
    /**
     * 发起支付宝支付
     *
     * @param Request $request 请求对象
     * @param array $req 请求参数
     * @param User|null $user 用户信息
     * @param Order $order 订单信息
     * @param array $detail 订单详细信息
     * @return array 支付参数
     *
     * @throws RunException
     */
    public static function payStart(
        Request $request,
        array $req,
        ?User $user,
        Order $order,
        array $detail
    ): array {
        // 读取商户信息
        $mchId = $order->mch_id ?: (int) config('order.default_mch_id', 0);
        $mch = OrderMerchant::query()->where('id', $mchId)->first();
        if (! $mch || ! $mch->hasAlipayConfig()) {
            throw new RunException('未设置有效支付宝收款商户，支付失败');
        }

        // 调用支付宝 API 生成支付 URL
        $alipay = new AlipaySDK($mch);

        // 生成扫码支付 URL
        $payUrl = $alipay->qrPay(
            $detail['order']['out_trade_no'],
            $detail['order']['detail'],
            number_format($detail['buyer_need_pay_price'], 2, '.', ''),
            '',
            $mchId
        );

        // 返回支付参数
        return [
            'payUrl' => $payUrl,
            'qrCode' => $payUrl, // 二维码内容
        ];
    }
}
