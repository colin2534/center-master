<?php

namespace App\Http\Controllers\Admin;

use App\Models\Order;
use App\Models\PaymentApiLog;
use App\Models\UserTransaction;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends AdminBaseController
{
    public function index(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->input('keyword', ''));
        $perPage = min(100, max(10, (int) $request->input('per_page', 20)));

        $query = Order::query()
            ->with(['user'])
            ->when($keyword !== '', function ($builder) use ($keyword) {
                $builder->where(function ($q) use ($keyword) {
                    $q->where('out_trade_no', 'like', "%{$keyword}%")
                        ->orWhere('channel_order_id', 'like', "%{$keyword}%")
                        ->orWhere('channel_trade_no', 'like', "%{$keyword}%")
                        ->orWhere('detail', 'like', "%{$keyword}%")
                        ->orWhereHas('user', function ($userQuery) use ($keyword) {
                            $userQuery
                                ->where('phone', 'like', "%{$keyword}%")
                                ->orWhere('nick_name', 'like', "%{$keyword}%")
                                ->orWhere('name', 'like', "%{$keyword}%");

                            if (is_numeric($keyword)) {
                                $userQuery->orWhere('id', (int) $keyword);
                            }
                        });

                    if (is_numeric($keyword)) {
                        $q->orWhere('id', (int) $keyword)
                            ->orWhere('user_id', (int) $keyword);
                    }
                });
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', (int) $request->input('status')))
            ->when($request->filled('channel'), fn ($q) => $q->where('channel', (int) $request->input('channel')))
            ->when($request->filled('goods_type'), fn ($q) => $q->where('goods_type', (int) $request->input('goods_type')))
            ->when($request->filled('created_from'), function ($q) use ($request) {
                $q->where('created_at', '>=', Carbon::parse((string) $request->input('created_from'))->startOfDay());
            })
            ->when($request->filled('created_to'), function ($q) use ($request) {
                $q->where('created_at', '<=', Carbon::parse((string) $request->input('created_to'))->endOfDay());
            })
            ->latest('id');

        $orders = $query->paginate($perPage);
        $items = collect($orders->items());
        $orderIds = $items->pluck('id')->filter()->values();
        $outTradeNos = $items->pluck('out_trade_no')->filter()->values();

        $logCounts = PaymentApiLog::query()
            ->where(function ($q) use ($orderIds, $outTradeNos) {
                $q->whereIn('order_id', $orderIds);
                if ($outTradeNos->isNotEmpty()) {
                    $q->orWhereIn('out_trade_no', $outTradeNos);
                }
            })
            ->selectRaw('COALESCE(order_id, 0) as order_key, out_trade_no, COUNT(*) as total')
            ->groupBy('order_key', 'out_trade_no')
            ->get();

        return $this->Success([
            'list' => $items->map(function (Order $order) use ($logCounts) {
                return array_merge($this->transformOrder($order), [
                    'payment_log_count' => $logCounts
                        ->filter(fn ($log) => (int) $log->order_key === (int) $order->id || $log->out_trade_no === $order->out_trade_no)
                        ->sum('total'),
                ]);
            })->values(),
            'total' => $orders->total(),
            'current_page' => $orders->currentPage(),
            'last_page' => $orders->lastPage(),
            'filters' => [
                'statuses' => $this->statusOptions(),
                'channels' => $this->channelOptions(),
                'goods_types' => $this->goodsTypeOptions(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $order = Order::query()
            ->with(['user', 'user.wallet'])
            ->findOrFail($id);

        $paymentLogs = PaymentApiLog::query()
            ->where(function ($q) use ($order) {
                $q->where('order_id', $order->id);
                if ($order->out_trade_no) {
                    $q->orWhere('out_trade_no', $order->out_trade_no);
                }
            })
            ->latest('id')
            ->limit(80)
            ->get();

        $walletTransactions = UserTransaction::query()
            ->where('order_id', $order->id)
            ->latest('id')
            ->limit(80)
            ->get();

        return $this->Success([
            'order' => array_merge($this->transformOrder($order), [
                'discount_data' => $order->discount_data,
                'goods_data' => $order->goods_data,
                'refund_data' => $order->refund_data,
                'channel_data' => $order->channel_data,
                'user_wallet' => [
                    'balance' => (float) ($order->user?->wallet?->balance ?? 0),
                    'balance_locked' => (float) ($order->user?->wallet?->balance_locked ?? 0),
                    'total_consumption' => (float) ($order->user?->wallet?->total_consumption ?? 0),
                ],
            ]),
            'payment_logs' => $paymentLogs->map(fn (PaymentApiLog $log) => $this->transformPaymentLog($log))->values(),
            'wallet_transactions' => $walletTransactions->map(fn (UserTransaction $transaction) => [
                'id' => $transaction->id,
                'type' => (bool) $transaction->type,
                'direction' => $transaction->type ? '收入' : '支出',
                'price' => (float) $transaction->price,
                'detail' => $transaction->detail,
                'transaction_type' => $transaction->transaction_type,
                'transaction_type_text' => $this->transactionTypeText((int) $transaction->transaction_type),
                'transaction_data' => $transaction->transaction_data,
                'transaction_at' => optional($transaction->transaction_at)->format(DATE_W3C),
                'created_at' => optional($transaction->created_at)->format(DATE_W3C),
            ])->values(),
        ]);
    }

    private function transformOrder(Order $order): array
    {
        $paid = in_array((int) $order->status, [
            Order::status_WAIT_SELLER_SEND_GOODS,
            Order::status_WAIT_BUYER_CONFIRM_GOODS,
            Order::status_FINISHED,
        ], true);

        return [
            'id' => $order->id,
            'user_id' => $order->user_id,
            'user_name' => $order->user?->nick_name ?: ($order->user?->name ?: ''),
            'user_phone' => $order->user?->phone,
            'out_trade_no' => $order->out_trade_no,
            'detail' => $order->detail,
            'goods_type' => $order->goods_type,
            'goods_type_text' => $this->goodsTypeText((int) $order->goods_type),
            'goods_id' => $order->goods_id,
            'order_price' => (float) ($order->order_price ?? 0),
            'discount_price' => (float) ($order->discount_price ?? 0),
            'buyer_pay_price' => $paid ? (float) ($order->buyer_pay_price ?? $order->order_price ?? 0) : 0.0,
            'refund_price' => (float) ($order->refund_price ?? 0),
            'status' => (int) $order->status,
            'status_text' => $this->statusText((int) $order->status),
            'channel' => $order->channel,
            'channel_text' => $this->channelText((int) $order->channel),
            'channel_order_id' => $order->channel_order_id,
            'channel_trade_no' => $order->channel_trade_no,
            'channel_payway' => $order->channel_payway,
            'channel_payway_name' => $order->channel_payway_name,
            'channel_sub_payway' => $order->channel_sub_payway,
            'channel_order_status' => $order->channel_order_status,
            'channel_payment' => $paid ? (float) ($order->channel_payment ?? $order->buyer_pay_price ?? $order->order_price ?? 0) : 0.0,
            'pay_date' => optional($order->pay_date)->format(DATE_W3C),
            'expired_at' => optional($order->expired_at)->format(DATE_W3C),
            'refunded_at' => optional($order->refunded_at)->format(DATE_W3C),
            'created_at' => optional($order->created_at)->format(DATE_W3C),
            'updated_at' => optional($order->updated_at)->format(DATE_W3C),
        ];
    }

    private function transformPaymentLog(PaymentApiLog $log): array
    {
        return [
            'id' => $log->id,
            'provider' => $log->provider,
            'order_id' => $log->order_id,
            'out_trade_no' => $log->out_trade_no,
            'endpoint' => $log->endpoint,
            'method' => $log->method,
            'http_status' => $log->http_status,
            'result_code' => $log->result_code,
            'biz_result_code' => $log->biz_result_code,
            'success' => (bool) $log->success,
            'duration_ms' => $log->duration_ms,
            'error_message' => $log->error_message,
            'request_payload' => $log->request_payload,
            'response_payload' => $log->response_payload,
            'created_at' => optional($log->created_at)->format(DATE_W3C),
        ];
    }

    private function statusText(int $status): string
    {
        return match ($status) {
            Order::status_WAIT_BUYER_PAY => '待支付',
            Order::status_WAIT_SELLER_SEND_GOODS => '已支付',
            Order::status_WAIT_BUYER_CONFIRM_GOODS => '待确认',
            Order::status_FINISHED => '已完成',
            Order::status_TRADE_CLOSED => '已关闭',
            Order::status_Refund => '已退款',
            default => '未知',
        };
    }

    private function channelText(int $channel): string
    {
        return match ($channel) {
            Order::Channel_weixin => '微信支付',
            Order::Channel_wallet => '余额支付',
            Order::Channel_alipay => '支付宝',
            Order::Channel_shouqianba => '收钱吧聚合支付',
            default => '未设置',
        };
    }

    private function goodsTypeText(int $goodsType): string
    {
        return match ($goodsType) {
            Order::goods_shop => '商城订单',
            Order::goods_workflow => '余额充值',
            default => '未知类型',
        };
    }

    private function transactionTypeText(int $type): string
    {
        return match ($type) {
            UserTransaction::TransactionType_Order => '订单支付',
            UserTransaction::TransactionType_SystemGift => '后台充值',
            UserTransaction::TransactionType_AiGateway => '模型扣费',
            UserTransaction::TransactionType_workflow => '工作流消费',
            UserTransaction::TransactionType_AgentSharing => '代理分成',
            UserTransaction::TransactionType_cashout => '余额提现',
            default => '未知流水',
        };
    }

    private function statusOptions(): array
    {
        return [
            ['value' => Order::status_WAIT_BUYER_PAY, 'label' => '待支付'],
            ['value' => Order::status_FINISHED, 'label' => '已完成'],
            ['value' => Order::status_TRADE_CLOSED, 'label' => '已关闭'],
            ['value' => Order::status_Refund, 'label' => '已退款'],
        ];
    }

    private function channelOptions(): array
    {
        return [
            ['value' => Order::Channel_weixin, 'label' => '微信支付'],
            ['value' => Order::Channel_wallet, 'label' => '余额支付'],
            ['value' => Order::Channel_alipay, 'label' => '支付宝'],
            ['value' => Order::Channel_shouqianba, 'label' => '收钱吧聚合支付'],
        ];
    }

    private function goodsTypeOptions(): array
    {
        return [
            ['value' => Order::goods_shop, 'label' => '商城订单'],
            ['value' => Order::goods_workflow, 'label' => '余额充值'],
        ];
    }
}
