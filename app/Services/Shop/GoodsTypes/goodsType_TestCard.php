<?php
namespace App\Services\Shop\GoodsTypes;
use App\Exceptions\RunException;
use App\Models\Goods;
use App\Models\GoodsPackage;
use App\Models\Order;
use App\Models\TestCard;
use App\Models\TestCardGroup;
use App\Models\User;
use App\Services\CommonQuery;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * 测评卡商品类型
 * 购买后自动生成测评卡卡号和密码
 */
class goodsType_TestCard extends GoodsTypeBase
{
    /**
     * @inheritDoc
     */
    public static function orderPayed(Order $order, Goods $goods, array &$goods_data, int $goods_data_index): void
    {
        $cardList = TestCard::createNewCard(
            user_id: $order->user_id,
            nb: $goods_data['goods_list'][$goods_data_index]['num'] * $goods_data['buy_nb'],
            goods_id: $goods->goods_data['test_goods_id'],
            view_report: $goods_data['goods_list'][$goods_data_index]['view_report'],
            group_id: $goods_data['goods_list'][$goods_data_index]['group_id'],
            expired_at: empty($goods->goods_data['expired_at']) ? null : new Carbon($goods->goods_data['expired_at']),
            note: empty($goods->goods_data['note']) ? '' : $goods->goods_data['note'],
        );
        $goods_data['goods_list'][$goods_data_index]['card'] = $cardList;
    }
    /**
     * @inheritDoc
     */
    public static function createOrder(User $user, Request $request, GoodsPackage $package, Goods $goods, array &$goods_data, int $goods_data_index): void
    {
        $group_id = $request->json('group_id', 0);
        $view_report = $request->json('view_report', true);

        if (is_numeric($group_id) && !empty($group_id)) {
            $group = TestCardGroup::find($group_id);
            if (!$group || $group->user_id != $user->id) throw new RunException('分组不存在');
            $goods_data['goods_list'][$goods_data_index]['group_id'] = $group_id;
        } else {
            $goods_data['goods_list'][$goods_data_index]['group_id'] = null;
        }
        if (is_bool($view_report) && !$view_report) {
            $goods_data['goods_list'][$goods_data_index]['view_report'] = false;
        } else {
            $goods_data['goods_list'][$goods_data_index]['view_report'] = true;
        }
    }
    /**
     * @inheritDoc
     */
    public static function GoodsDataTransform(Goods $goods, array &$order_goods_data, int $order_goods_data_index, array &$transOut, string $action_type = 'user_list', ?CommonQuery $query = null)
    {
        parent::GoodsDataTransform($goods, $order_goods_data, $order_goods_data_index, $transOut, $action_type, $query);

    }
}
