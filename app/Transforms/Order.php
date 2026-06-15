<?php
namespace App\Transforms;
class Order extends Transforms
{
    /**
     * @param \App\Models\Order $item
     * @return array
     */
    public function transform($item): array
    {
        $return = [
            'id' => $item->id,
            'out_trade_no' => $item->out_trade_no,
            'user_id' => $item->user_id,
            'goods_type' => $item->goods_type,
            'goods_type_name' => \App\Models\Order::GoodsList[$item->goods_type]['name'],
            'goods_id' => $item->goods_id,
            'order_price' => $item->order_price,
            'discount_price' => $item->discount_price,
            'discount_data' => $item->discount_data,
            'buyer_pay_price' => $item->buyer_pay_price,
            'refund_price' => $item->refund_price,
            'detail' => $item->detail,
            'status' => $item->status,
            'coupon_id' => $item->coupon_id,
            'channel' => $item->channel,
            'channel_order_id' => $item->channel_order_id,
            'channel_trade_no' => $item->channel_trade_no,
            'channel_payway' => $item->channel_payway,
            'channel_payway_name' => $item->channel_payway_name,
            'channel_sub_payway' => $item->channel_sub_payway,
            'channel_order_status' => $item->channel_order_status,
            'pay_type' => $item->pay_type,
            'pay_date' => $item->pay_date?->format(DATE_W3C) ?? null,
            'posted_date' => $item->posted_date?->format(DATE_W3C) ?? null,
            'received_date' => $item->received_date?->format(DATE_W3C) ?? null,
            'refunded_at' => $item->refunded_at?->format(DATE_W3C) ?? null,
            'expired_at' => $item->expired_at?->format(DATE_W3C) ?? null,
            'created_at' => $item->created_at?->format(DATE_W3C) ?? null,
            'updated_at' => $item->updated_at?->format(DATE_W3C) ?? null,
        ];

        if ($this->action_type == 'user_detail' || $this->action_type == 'admin_detail') {
            $return['discount_data'] = $item->discount_data;
            $return['refund_data'] = $item->refund_data;
        }

        if ($this->action_type == 'admin_list' || $this->action_type == 'admin_detail') {
            $return['channel_handling_fee'] = $item->channel_handling_fee;
            $return['payport_gained_date'] = $item->payport_gained_date?->format(DATE_W3C) ?? null;
        }
        if ($this->action_type == 'admin_detail') {
            $return['channel_data'] = $item->channel_data;
        }

        // 调用订单扩展
        /** @var \App\Services\Order\Events\Event $class */
        $class = \App\Models\Order::GoodsList[$item->goods_type]['class'];
        $return['goods_data'] = $class::GoodsDataTransform($item->goods_data, $this->action_type, $this);
        return $return;
    }

    public function getExtends($extends): array
    {
        return $extends;
    }
}
