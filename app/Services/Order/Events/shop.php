<?php
namespace App\Services\Order\Events;
use App\Models\Goods;
use App\Models\Order;
use App\Services\CommonQuery;
use App\Services\OrderAction;

/**
 * $goods_data的数据结构:
 * array {
 *     buy_nb: number, // 购买数量
 *     goods_list: array // 商品数据列表，直接从`goods_packages.goods`复制的数据，购买时填写的额外参数也包含在对应的商品item内
 * }
 */
class shop
{
    use Event;

    public static function orderPayed(Order $order): void
    {
        // 处理商品类型扩展
        $needSendPackage = false;
        $goods_data = $order->goods_data ?? [];
        for ($i = 0; $i < count($goods_data['goods_list']); $i++) {
            $goods = Goods::find($goods_data['goods_list'][$i]['goods_id']);
            /** @var \App\Services\Shop\GoodsTypes\GoodsTypeBase $class */
            $class = Goods::TypeSet[$goods->goods_type]['class'];
            $class::orderPayed(
                order: $order,
                goods: $goods,
                goods_data: $goods_data,
                goods_data_index: $i,
            );
            if (Goods::TypeSet[$goods->goods_type]['needSendPackage']) {
                $needSendPackage = true;
            }
        }
        $order->goods_data = $goods_data;
        $order->save();

        // 如果不需要发货，直接标记订单完成
        if (!$needSendPackage) {
            OrderAction::toFinished($order);
        }
    }

    public static function GoodsDataTransform(array $goods_data, string $action_type='user_list', ?CommonQuery $query=null): array {
        $return = [];
        // 商品包过来的数据，需要封装一下
        if ($action_type == 'shop_list' || $action_type == 'shop_detail') {
            $goods_data = [
                'goods_list' => $goods_data,
            ];
        } else {
            // 订单过来的数据，添加基础内容进来
            $return['buy_nb'] = $goods_data['buy_nb'];
        }

        for ($i = 0; $i < count($goods_data['goods_list']); $i++)
        {
            $goods = $query->GetGoods($goods_data['goods_list'][$i]['goods_id']);
            $item = [
                'goods_id' => $goods_data['goods_list'][$i]['goods_id'],
                'num' => $goods_data['goods_list'][$i]['num'],
            ];
            /** @var \App\Services\Shop\GoodsTypes\GoodsTypeBase $class */
            $class = Goods::TypeSet[$goods->goods_type]['class'];
            $class::GoodsDataTransform(
                goods: $goods,
                order_goods_data: $goods_data,
                order_goods_data_index: $i,
                transOut: $item,
                action_type: $action_type,
                query: $query,
            );
            $return[] = $item;
        }
        return $return;
    }
}
