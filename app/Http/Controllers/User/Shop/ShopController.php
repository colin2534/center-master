<?php

namespace App\Http\Controllers\User\Shop;

use App\Http\Controllers\Controller;
use App\Models\Goods;
use App\Models\GoodsPackage;
use App\Models\Order;
use App\Models\User;
use App\Services\CommonQuery;
use App\Services\OrderAction;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 商店模块控制器（用户中心子模块）
 *
 * 说明：
 * - 商店商品类型：goods 表的 goods_type 字段，如 TestCard、Material
 * - 订单商品类型：orders 表的 goods_type 字段，是订单模块定义的常量
 * - 两者通过 config/shop.php 配置进行映射
 */
class ShopController extends Controller
{
    /**
     * 获取商品包列表（货架）
     */
    public function packageList(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $perPage = $request->input('per_page', 20);

        $query = GoodsPackage::query()
            ->where('is_enable', true)
            ->orderBy('created_at', 'desc');

        $paginator = $query->paginate($perPage);

        $common_query = new CommonQuery();
        return $this->transform($paginator, function (GoodsPackage $package) use ($user, $common_query) {
            return [
                'id' => $package->id,
                'title' => $package->title,
                'detail' => $package->detail,
                'goods' => \App\Services\Order\Events\shop::GoodsDataTransform($package->goods, 'shop_list', $common_query),
                'price' => $package->getPriceForGroup($user->group_id),
            ];
        });
    }

    /**
     * 获取商品包详情
     */
    public function packageDetail(Request $request, int $id): JsonResponse
    {
        $user = $request->user('web');
        $package = GoodsPackage::find($id);
        if (! $package || ! $package->is_enable) return $this->Error('商品包不存在');

        $common_query = new CommonQuery();
        return $this->Success([
            'id' => $package->id,
            'title' => $package->title,
            'detail' => $package->detail,
            'goods' => \App\Services\Order\Events\shop::GoodsDataTransform($package->goods, 'shop_detail', $common_query),
            'price' => $package->getPriceForGroup($user->group_id),
        ]);
    }

    /**
     * 购买商品包（创建订单）
     *
     * 下单逻辑：
     * 1. 将货架的 goods 数据复制到 orders.goods_data
     * 2. orders.goods_id 记录商品包的 id
     * 3. orders.goods_type 使用订单模块定义的商品类型（通过映射配置）
     */
    public function buy(Request $request, int $packageId): JsonResponse
    {
        $user = $request->user('web');
        $buy_nb = $request->json('buy_nb', 1);
        if (!is_numeric($buy_nb) || $buy_nb < 0) $buy_nb = 1;
        if ($buy_nb > 1000) $buy_nb = 1000;

        // 获取商品包
        $package = GoodsPackage::find($packageId);
        if (! $package || ! $package->is_enable) return $this->Error('商品包不存在');
        // 获取商品价格
        $price = $package->getPriceForGroup($user->group_id);
        if ($price <= 0) return $this->Error('商品包价格异常');
        if (empty($package->goods)) return $this->Error('商品包内无有效商品');

        // 创建订单
        try {
            $order = DB::transaction(function () use ($user, $package, $price, $request, $buy_nb) {
                $order_goods_data = [
                    'buy_nb' => $buy_nb,
                    'goods_list' => $package->goods ?? []
                ];
                // 创建订单前检查和梳理数据
                for ($i = 0; $i < count($order_goods_data['goods_list']); $i++) {
                    $goods = Goods::find($order_goods_data['goods_list'][$i]['goods_id']);
                    if (!$goods) return $this->Error('商品包内有无效商品');
                    /** @var \App\Services\Shop\GoodsTypes\GoodsTypeBase $class */
                    $class = Goods::TypeSet[$goods->goods_type]['class'];
                    $class::createOrder(
                        user: $user,
                        request: $request,
                        package: $package,
                        goods: $goods,
                        goods_data: $order_goods_data,
                        goods_data_index: $i,
                    );
                }
                // 创建订单
                $order = OrderAction::create(
                    user: $user,
                    order_price: $price * $buy_nb,
                    detail: $package->title . ($buy_nb ? ' x'.$buy_nb.'份' : ''),
                    goods_type: Order::goods_shop, // 订单商品类型
                    goods_id: $package->id, // 商品包 ID
                    goods_data: $order_goods_data, // 复制的 goods 数据
                    expired_at: Carbon::now()->addDay()
                );
                return $order;
            });

            return $this->Success([
                'order_id' => $order->id,
                'out_trade_no' => $order->out_trade_no,
                'price' => $order->order_price,
            ], '订单创建成功');
        } catch (\Exception $e) {
            return $this->Error('订单创建失败：'.$e->getMessage());
        }
    }
}
