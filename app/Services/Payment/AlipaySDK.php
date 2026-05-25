<?php

namespace App\Services\Payment;

use Alipay\EasySDK\Kernel\Config;
use Alipay\EasySDK\Kernel\Factory;
use App\Exceptions\RunException;
use App\Models\OrderMerchant;

/**
 * 支付宝支付 SDK（基于支付宝官方 EasySDK）
 */
class AlipaySDK
{
    protected OrderMerchant $merchant;

    protected bool $isInitialized = false;

    public function __construct(OrderMerchant $merchant)
    {
        $this->merchant = $merchant;
    }

    /**
     * 初始化 SDK 配置
     *
     * @throws RunException
     */
    protected function init(): void
    {
        if ($this->isInitialized) {
            return;
        }

        if (! $this->merchant->alipay_app_id) {
            throw new RunException('支付宝 AppID 未配置');
        }

        if (! $this->merchant->alipay_private_key) {
            throw new RunException('支付宝应用私钥未配置');
        }

        $options = new Config;
        $options->protocol = 'https';
        $options->gatewayHost = 'openapi.alipay.com';
        $options->signType = $this->merchant->alipay_sign_type ?? 'RSA2';
        $options->appId = $this->merchant->alipay_app_id;
        $options->merchantPrivateKey = $this->merchant->alipay_private_key;
        $options->alipayPublicKey = $this->merchant->alipay_public_key;
        $options->notifyUrl = config('order.alipay_notify_url');

        Factory::setOptions($options);
        $this->isInitialized = true;
    }

    /**
     * 生成手机网站支付 URL
     *
     * @param  string  $outTradeNo  商户订单号
     * @param  string  $subject  订单标题
     * @param  string  $totalAmount  订单金额（元）
     * @param  string  $body  订单描述
     * @return string 支付 URL
     *
     * @throws RunException
     */
    public function wapPay(string $outTradeNo, string $subject, string $totalAmount, string $body = ''): string
    {
        try {
            $this->init();

            $response = Factory::payment()->wap()->pay(
                $subject,
                $outTradeNo,
                $totalAmount,
                $body
            );

            if ($response->code !== '10000') {
                throw new RunException('支付宝下单失败：'.($response->subMsg ?? $response->msg ?? '未知错误'));
            }

            return $response->body;
        } catch (\Exception $e) {
            throw new RunException('支付宝 WAP 支付失败：'.$e->getMessage());
        }
    }

    /**
     * 生成扫码支付 URL（预下单，生成二维码）
     *
     * @param  string  $outTradeNo  商户订单号
     * @param  string  $subject  订单标题
     * @param  string  $totalAmount  订单金额（元）
     * @param  string  $body  订单描述
     * @param  int  $mchId  商户 ID
     * @return string 二维码内容（支付宝订单 URL）
     *
     * @throws RunException
     */
    public function qrPay(string $outTradeNo, string $subject, string $totalAmount, string $body = '', int $mchId = 0): string
    {
        try {
            $this->init();

            // 设置本次调用的异步通知地址
            $notifyUrl = config('order.alipay_notify_url');
            $notifyUrl = str_replace('{MchId}', (string) $mchId, $notifyUrl);

            // 使用 precreate 接口生成二维码（扫码支付）
            $response = Factory::payment()->faceToFace()->preCreate(
                $subject,
                $outTradeNo,
                $totalAmount
            )->asyncNotify($notifyUrl);

            if ($response->code !== '10000') {
                throw new RunException('支付宝下单失败：'.($response->subMsg ?? $response->msg ?? '未知错误'));
            }

            // 返回二维码链接
            return $response->qrCode;
        } catch (\Exception $e) {
            throw new RunException('支付宝扫码支付失败：'.$e->getMessage());
        }
    }

    /**
     * 查询订单状态
     *
     * @param  string  $outTradeNo  商户订单号
     * @return array 订单状态
     *
     * @throws RunException
     */
    public function query(string $outTradeNo): array
    {
        try {
            $this->init();

            $response = Factory::payment()->common()->query($outTradeNo);

            if ($response->code !== '10000') {
                throw new RunException('查询失败：'.($response->subMsg ?? $response->msg ?? '未知错误'));
            }

            return [
                'trade_no' => $response->tradeNo ?? '',
                'out_trade_no' => $response->outTradeNo ?? '',
                'trade_status' => $response->tradeStatus ?? '',
                'total_amount' => $response->totalAmount ?? '',
                'buyer_logon_id' => $response->buyerLogonId ?? '',
            ];
        } catch (\Exception $e) {
            throw new RunException('查询支付宝订单状态失败：'.$e->getMessage());
        }
    }

    /**
     * 验证支付宝回调签名
     *
     * @param  array  $params  回调参数
     * @return bool 验证结果
     *
     * @throws RunException
     */
    public function verifyNotify(array $params): bool
    {
        try {
            $this->init();

            // 使用官方 SDK 的 verifyNotify 方法验签
            $result = Factory::util()->paymentCommon()->verifyNotify($params);

            return $result;
        } catch (\Exception $e) {
            throw new RunException('支付宝回调验签失败：'.$e->getMessage());
        }
    }

    /**
     * 退款
     *
     * @param  string  $tradeNo  支付宝交易号
     * @param  string  $outTradeNo  商户订单号
     * @param  string  $refundAmount  退款金额
     * @param  string  $refundReason  退款原因
     * @return array 退款结果
     *
     * @throws RunException
     */
    public function refund(string $tradeNo, string $outTradeNo, string $refundAmount, string $refundReason = ''): array
    {
        try {
            $this->init();

            $response = Factory::payment()->common()->refund(
                $tradeNo,
                $outTradeNo,
                $refundAmount,
                $refundReason
            );

            if ($response->code !== '10000') {
                throw new RunException('退款失败：'.($response->subMsg ?? $response->msg ?? '未知错误'));
            }

            return [
                'trade_no' => $response->tradeNo ?? '',
                'out_trade_no' => $response->outTradeNo ?? '',
                'fund_change' => $response->fundChange ?? '',
                'refund_fee' => $response->refundFee ?? '',
            ];
        } catch (\Exception $e) {
            throw new RunException('支付宝退款失败：'.$e->getMessage());
        }
    }

    /**
     * 关闭订单
     *
     * @param  string  $outTradeNo  商户订单号
     * @return bool 关闭结果
     *
     * @throws RunException
     */
    public function close(string $outTradeNo): bool
    {
        try {
            $this->init();

            $response = Factory::payment()->common()->close($outTradeNo);

            return $response->code === '10000';
        } catch (\Exception $e) {
            throw new RunException('关闭支付宝订单失败：'.$e->getMessage());
        }
    }
}
