<?php

namespace App\Services\Payment;

use App\Exceptions\RunException;
use App\Models\Order;
use App\Models\OrderMerchant;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * 微信扫码支付（PC 网页端）
 */
class PayType_weixin_qrcode extends PayType
{
    /**
     * 发起微信扫码支付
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
        $mchId = $order->mch_id ?: config('order.default_mch_id', 0);
        $mch = OrderMerchant::query()->where('id', $mchId)->first();
        if (! $mch || ! $mch->hasWxConfig()) {
            throw new RunException('未设置有效微信收款商户，支付失败');
        }

        $sdk = new WechatPaySDK2($mch);
        $req_data = $sdk->api(
            '/v3/pay/transactions/native',
            'POST',
            [
                'mchid' => $mch->wx_mchid,
                'out_trade_no' => $order->out_trade_no,
                'appid' => $mch->wx_appid,
                'description' => $order->detail,
                'notify_url' => self::buildNotifyUrl($mchId),
                'amount' => [
                    'total' => (int) bcmul($detail['buyer_need_pay_price'], 100),
                    'currency' => 'CNY',
                ],
            ]
        );

        // 返回二维码链接
        return [
            'payUrl' => $req_data['code_url'],
            'qrCode' => $req_data['code_url'], // 二维码内容
        ];
    }

    /**
     * 构建微信支付回调 URL
     *
     * @param  int  $mchId  商户 ID
     * @return string 回调 URL
     */
    private static function buildNotifyUrl(int $mchId): string
    {
        $notifyUrl = config('order.weixin_notify_url');

        return str_replace('{MchId}', (string) $mchId, $notifyUrl);
    }
}
