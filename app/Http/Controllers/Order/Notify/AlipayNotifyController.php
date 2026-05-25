<?php

namespace App\Http\Controllers\Order\Notify;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderMerchant;
use App\Services\OrderAction;
use App\Services\Payment\AlipaySDK;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AlipayNotifyController extends Controller
{
    /**
     * 支付宝回调通知
     *
     * @param  Request  $request  请求对象
     * @param  int  $mchId  商户 ID
     * @return string 响应结果
     */
    public function index(Request $request, int $mchId): string
    {
        try {
            // 获取回调参数
            $params = $request->all();

            // 查询商户
            $mch = OrderMerchant::query()->where('id', $mchId)->first();
            if (! $mch) {
                throw new RunException('商户配置不存在');
            }

            $alipay = new AlipaySDK($mch);
            if (! $alipay->verifyNotify($params)) {
                throw new RunException('签名验证失败');
            }

            // 检查交易状态
            $tradeStatus = $params['trade_status'] ?? '';
            if ($tradeStatus !== 'TRADE_SUCCESS' && $tradeStatus !== 'TRADE_FINISHED') {
                throw new RunException('交易状态异常');
            }

            // 将订单标记为已支付
            DB::transaction(function () use ($params, $mch) {
                $outTradeNo = $params['out_trade_no'] ?? '';

                // 查询订单并加锁
                $order = Order::query()
                    ->where('out_trade_no', $outTradeNo)
                    ->lockForUpdate()
                    ->first();

                if ($order && $order->status === Order::status_WAIT_BUYER_PAY) {
                    // 记录付款金额
                    $order->buyer_pay_price = (float) $params['total_amount'];
                    $order->channel_order_id = $params['trade_no'] ?? '';
                    $order->channel_data = $params;
                    $order->channel = Order::Channel_alipay;

                    if (! $order->mch_id) {
                        $order->mch_id = $mch->id;
                    }

                    // 标记已付款
                    OrderAction::toPayed($order);
                }
            });

            // 返回成功响应
            return 'success';
        } catch (\Exception $e) {
            Log::error(
                '支付宝回调错误',
                [
                    'message' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                    'request' => $request->all(),
                ]
            );

            return 'fail';
        }
    }
}
