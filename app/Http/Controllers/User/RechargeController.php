<?php

namespace App\Http\Controllers\User;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\RechargePlan;
use App\Services\OrderAction;
use App\Services\Payment\ShouqianbaService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RechargeController extends Controller
{
    private const FIXED_AMOUNTS = [10, 20, 50, 100];

    public function options(): JsonResponse
    {
        $plans = RechargePlan::configuredPlans()->values();

        return $this->Success([
            'amounts' => $plans->pluck('recharge_amount')->map(fn ($amount) => (float) $amount)->values(),
            'plans' => $plans,
            'custom_enabled' => app()->environment('local'),
            'payment_enabled' => app(ShouqianbaService::class)->isReady(),
            'payways' => config('shouqianba.supported_payways', []),
            'payment_note' => '收钱吧聚合支付，支持微信、支付宝、云闪付；实际可用渠道以正式商户开通为准。',
        ]);
    }

    public function create(Request $request, ShouqianbaService $shouqianba): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999'],
            'coupon_code' => ['nullable', 'string', 'max:64'],
            'payway' => ['nullable', 'string', 'in:2,3,17'],
        ], [
            'amount.required' => '请选择充值金额',
            'amount.numeric' => '充值金额必须是数字',
            'amount.min' => '充值金额最小为 0.01 元',
        ]);

        if (!$shouqianba->isReady()) {
            return $this->Error('收钱吧正式商户未激活，暂不能生成收款码');
        }

        $amount = round((float) $validated['amount'], 2);
        $plan = RechargePlan::configuredPlans()
            ->first(fn (array $item) => abs((float) $item['recharge_amount'] - $amount) < 0.001);

        if (!app()->environment('local') && !$plan) {
            return $this->Error('当前仅支持固定金额充值');
        }

        $creditAmount = round((float) ($plan['credit_amount'] ?? $amount), 2);

        $user = $request->user('web');
        $couponCode = trim((string) ($validated['coupon_code'] ?? ''));
        $payway = (string) ($validated['payway'] ?? config('shouqianba.payway', '3'));

        try {
            $order = DB::transaction(function () use ($user, $amount, $creditAmount, $couponCode) {
                $order = OrderAction::create(
                    user: $user,
                    order_price: $amount,
                    detail: "余额充值 {$amount} 元",
                    goods_type: Order::goods_workflow,
                    goods_id: 0,
                    goods_data: [
                        'recharge_amount' => $amount,
                        'credit_amount' => $creditAmount,
                        'balance' => $creditAmount,
                        'source' => 'shouqianba_recharge',
                    ],
                    expired_at: Carbon::now()->addMinutes((int) config('shouqianba.order_expire_minutes', 4)),
                    discount_data: [
                        'coupon_code' => $couponCode,
                        'coupon_reserved' => $couponCode !== '',
                    ],
                );

                $order->out_trade_no = 'RC'.date('YmdHis').Str::upper(Str::random(8)).$order->id;
                $order->save();

                return $order;
            });

            $payment = $shouqianba->precreate($order, $payway);
            $order->refresh();
            $order->load('user.wallet');

            return $this->Success($this->transformOrder($order, $payment));
        } catch (RunException $e) {
            return $this->Error($e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            return $this->Error('充值订单创建失败，请稍后重试');
        }
    }

    public function show(Request $request, string $outTradeNo, ShouqianbaService $shouqianba): JsonResponse
    {
        $order = Order::query()
            ->where('out_trade_no', $outTradeNo)
            ->where('user_id', $request->user('web')->id)
            ->first();

        if (!$order) {
            return $this->Error('充值订单不存在');
        }

        $queryResponse = null;
        if ($order->status === Order::status_WAIT_BUYER_PAY) {
            try {
                $queryResponse = $shouqianba->query($order);
                $order = $shouqianba->syncQueryResult($order, $queryResponse, 'query');
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $order->load('user.wallet');

        return $this->Success($this->transformOrder($order, null, $queryResponse));
    }

    public function pending(Request $request, ShouqianbaService $shouqianba): JsonResponse
    {
        $order = Order::query()
            ->where('user_id', $request->user('web')->id)
            ->where('goods_type', Order::goods_workflow)
            ->where('channel', Order::Channel_shouqianba)
            ->where('status', Order::status_WAIT_BUYER_PAY)
            ->where('out_trade_no', 'like', 'RC%')
            ->where(function ($query) {
                $query->whereNull('expired_at')
                    ->orWhere('expired_at', '>', Carbon::now());
            })
            ->orderByDesc('id')
            ->first();

        if (!$order) {
            return $this->Success(null);
        }

        $queryResponse = null;
        try {
            $queryResponse = $shouqianba->query($order);
            $order = $shouqianba->syncQueryResult($order, $queryResponse, 'query');
        } catch (\Throwable $e) {
            report($e);
        }

        $order->load('user.wallet');

        return $this->Success($this->transformOrder($order, null, $queryResponse));
    }

    public function history(Request $request, ShouqianbaService $shouqianba): JsonResponse
    {
        $page = max(1, (int) $request->query('page', 1));
        $pageSize = min(50, max(10, (int) $request->query('page_size', 10)));

        $query = Order::query()
            ->where('user_id', $request->user('web')->id)
            ->where('goods_type', Order::goods_workflow)
            ->where('channel', Order::Channel_shouqianba)
            ->where('out_trade_no', 'like', 'RC%')
            ->orderByDesc('id');

        $total = (clone $query)->count();
        $orders = $query
            ->forPage($page, $pageSize)
            ->get();

        $orders = $orders->map(function (Order $order) use ($shouqianba) {
            if ($order->status === Order::status_WAIT_BUYER_PAY) {
                try {
                    $queryResponse = $shouqianba->query($order);
                    $order = $shouqianba->syncQueryResult($order, $queryResponse, 'history_query');
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            return $order->refresh()->load('user.wallet');
        });

        return $this->Success([
            'list' => $orders->map(fn (Order $order) => $this->transformOrder($order))->values(),
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'last_page' => (int) max(1, ceil($total / $pageSize)),
            ],
        ]);
    }

    public function repay(Request $request, string $outTradeNo, ShouqianbaService $shouqianba): JsonResponse
    {
        $order = Order::query()
            ->where('out_trade_no', $outTradeNo)
            ->where('user_id', $request->user('web')->id)
            ->first();

        if (!$order) {
            return $this->Error('充值订单不存在');
        }

        if ($order->status !== Order::status_WAIT_BUYER_PAY) {
            return $this->Error('当前订单状态不允许重新发起支付');
        }

        if ($order->expired_at && Carbon::parse($order->expired_at)->isPast()) {
            return $this->Error('当前订单已过期，请重新创建订单');
        }

        try {
            $queryResponse = $shouqianba->query($order);
            $order = $shouqianba->syncQueryResult($order, $queryResponse, 'repay_query');
            $order->refresh()->load('user.wallet');

            return $this->Success($this->transformOrder($order, null, $queryResponse));
        } catch (RunException $e) {
            return $this->Error($e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            return $this->Error('重新支付状态查询失败，请稍后重试');
        }
    }

    private function transformOrder(Order $order, ?array $payment = null, ?array $queryResponse = null): array
    {
        $paid = in_array((int) $order->status, [
            Order::status_WAIT_SELLER_SEND_GOODS,
            Order::status_WAIT_BUYER_CONFIRM_GOODS,
            Order::status_FINISHED,
        ], true);
        $paidAmount = $paid ? (float) ($order->channel_payment ?? $order->buyer_pay_price ?? $order->order_price ?? 0) : 0.0;
        $goodsData = is_array($order->goods_data) ? $order->goods_data : [];
        $creditAmount = round((float) ($goodsData['balance'] ?? $goodsData['credit_amount'] ?? $order->order_price ?? 0), 2);

        return [
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'user_name' => $order->user?->nick_name ?: ($order->user?->name ?: ($order->user?->phone ?: '')),
            'out_trade_no' => $order->out_trade_no,
            'amount' => (float) $order->order_price,
            'recharge_amount' => (float) $order->order_price,
            'credit_amount' => $creditAmount,
            'bonus_amount' => max(0, round($creditAmount - (float) $order->order_price, 2)),
            'paid_amount' => $paidAmount,
            'status' => $order->status,
            'status_text' => $this->statusText((int) $order->status),
            'paid' => $paid,
            'closed' => (int) $order->status === Order::status_TRADE_CLOSED,
            'can_repay' => (int) $order->status === Order::status_WAIT_BUYER_PAY
                && (!$order->expired_at || Carbon::parse($order->expired_at)->isFuture()),
            'expired_at' => optional($order->expired_at)->format(DATE_W3C),
            'created_at' => optional($order->created_at)->format(DATE_W3C),
            'updated_at' => optional($order->updated_at)->format(DATE_W3C),
            'qr_code' => $payment['qr_code'] ?? ($order->channel_data['precreate']['biz_response']['data']['qr_code'] ?? null),
            'payway' => $order->channel_payway ?? ($payment['payway'] ?? ($order->channel_data['precreate']['biz_response']['data']['payway'] ?? config('shouqianba.payway', '3'))),
            'payway_name' => $order->channel_payway_name,
            'wallet' => [
                'balance' => (float) ($order->user?->wallet?->balance ?? 0),
            ],
        ];
    }

    private function statusText(int $status): string
    {
        return match ($status) {
            Order::status_WAIT_BUYER_PAY => '待支付',
            Order::status_FINISHED => '已到账',
            Order::status_TRADE_CLOSED => '已关闭',
            Order::status_Refund => '已退款',
            default => '处理中',
        };
    }
}
