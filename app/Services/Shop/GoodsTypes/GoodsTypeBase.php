<?php
namespace App\Services\Shop\GoodsTypes;
use App\Models\Goods;
use App\Models\GoodsPackage;
use App\Models\Order;
use App\Models\User;
use App\Services\CommonQuery;
use Illuminate\Http\Request;

/**
 * 商品类型扩展基类
 * 所有商品类型扩展类都应继承此类
 */
abstract class GoodsTypeBase
{
    /**
     * 订单支付完成后触发的事件
     * @param  Order  $order  订单
     * @param  Goods $goods
     * @param array{
     *      'buy_nb': int, // 购买份数
     *      'goods_list': array, // 商品数据列表
     *  } $goods_data 订单数据
     * @param  int $goods_data_index
     */
    public static function orderPayed(Order $order, Goods $goods, array &$goods_data, int $goods_data_index): void {}

    /**
     * 下单前额外数据处理
     * @param User $user
     * @param Request $request
     * @param GoodsPackage $package
     * @param Goods $goods
     * @param array{
     *      'buy_nb': int, // 购买份数
     *      'goods_list': array, // 商品数据列表
     *  } $goods_data
     * @param int $goods_data_index
     * @return void
     */
    public static function createOrder(User $user, Request $request, GoodsPackage $package, Goods $goods, array &$goods_data, int $goods_data_index): void {}

    /**
     * 将商品数据转换格式。<br>
     * action_type=user_list 用户端展示列表。<br>
     * action_type=user_detail 用户端展示详细。<br>
     * action_type=admin_list 管理端展示列表。<br>
     * action_type=admin_detail 管理端展示详细。<br>
     * action_type=shop_list 商店展示列表。<br>
     * action_type=shop_detail 商店显示详细。<br>
     * @param Goods $goods 转换的商品
     * @param array{
     *     'buy_nb': int, // 购买份数
     *     'goods_list': array, // 商品数据列表
     * } $order_goods_data 在订单存储的原始数据
     * @param int $order_goods_data_index 当前处理的item索引
     * @param array $transOut 转换后的数据
     * @param string $action_type 转换给谁看
     * @param CommonQuery|null $query 带内部缓存的快速查询工具
     */
    public static function GoodsDataTransform(
        Goods        $goods,
        array        &$order_goods_data,
        int          $order_goods_data_index,
        array        &$transOut,
        string       $action_type='user_list',
        ?CommonQuery $query=null
    ) {
        $transOut['type'] = $goods->goods_type;
        $transOut['type_name'] = Goods::TypeSet[$goods->goods_type]['name'];
        $transOut['goods_name'] = $goods->name;
    }
}
