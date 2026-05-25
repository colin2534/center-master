<?php

namespace App\Http\Controllers\Order\Notify;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderMerchant;
use App\Services\OrderAction;
use App\Services\Payment\WechatPaySDK2;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WechatNotifyController extends Controller
{
    public function index(Request $request, $mchId)
    {
        Log::debug('order.notify.weixin', $request->all());
        try {
            // 只处理支付成功事件
            if ($request->json('event_type') == 'TRANSACTION.SUCCESS') {
                $body = $request->getContent();
                $nonce = $request->header('wechatpay-nonce');
                $serial = $request->header('wechatpay-serial');
                $signature = $request->header('wechatpay-signature');
                $signature_type = $request->header('wechatpay-signature-type');
                $timestamp = $request->header('wechatpay-timestamp');

                // 查询商户
                $mch = OrderMerchant::find($mchId);
                if (! $mch) {
                    throw new RunException('商户配置不存在');
                }

                $sdk = new WechatPaySDK2($mch);
                $result = $sdk->responseSignCheck(
                    $body,
                    $nonce,
                    $serial,
                    $timestamp,
                    $signature_type,
                    $signature,
                );
                if ($result === false) {
                    throw new RunException('签名错误，请求不被接受', [], 10001);
                }

                // 验证签名并解密数据
                $resource = $request->input('resource');
                if (! $resource) {
                    throw new RunException('参数丢失');
                }
                $decryptedData = json_decode($sdk->v3dedata(
                    $resource['ciphertext'],
                    $resource['nonce'],
                    $resource['associated_data']
                ), true, 512, JSON_BIGINT_AS_STRING);

                // 将订单标记为已支付
                DB::transaction(function () use ($decryptedData, $mch) {
                    // 查询订单并加锁
                    $order = Order::query()
                        ->where('out_trade_no', $decryptedData['out_trade_no'])
                        ->lockForUpdate()
                        ->first();

                    if ($order && $order->status === Order::status_WAIT_BUYER_PAY) {
                        // 记录付款金额（分转元）
                        $order->buyer_pay_price = bcdiv((string) $decryptedData['amount']['total'], 100, 2);
                        $order->channel_order_id = $decryptedData['transaction_id'];
                        $order->channel_data = $decryptedData;
                        $order->channel = Order::Channel_weixin;

                        if (! $order->mch_id) {
                            $order->mch_id = $mch->id;
                        }

                        // 标记已付款
                        OrderAction::toPayed($order);
                    }
                });
            }

            // 返回成功响应
            return response()->noContent();
        } catch (\Exception $e) {
            Log::error(
                '微信支付回调错误',
                [
                    'message' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                    'request' => $request->all(),
                ]
            );

            return response()->json(
                [
                    'code' => 'FAIL',
                    'message' => $e->getMessage().' code:'.$e->getCode(),
                ],
                401,
                ['Content-Type' => 'application/json']
            );
        }
    }
}
