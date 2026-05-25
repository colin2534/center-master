<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Order as OrderModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class Order extends Controller
{
    /**
     * 获取订单列表（带分页和查询）
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $perPage = $request->input('per_page', 20);

        $id = $request->input('id');
        $outTradeNo = $request->input('out_trade_no');
        $status = $request->input('status', '');

        $query = OrderModel::query()->where('user_id', $user->id);
        if (!empty($id)) $query->where('id', $id);
        if (!empty($outTradeNo)) $query->where('out_trade_no', $outTradeNo);
        if ($status !== '' && is_numeric($status)) $query->where('status', $status);

        $paginator = $query->orderBy('id', 'desc')->paginate($perPage);
        $transform = new \App\Transforms\Order('user_list');
        return $this->transform(
            $paginator,
            [$transform, 'transform'],
            [
                'statusList' => \App\Models\Order::statusList,
                'channelList' => \App\Models\Order::Channel_List,
            ]
        );
    }

    /**
     * 获取订单详情
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user('web');
        $order = OrderModel::find($id);

        if (!$order || $order->user_id != $user->id) return $this->Error('订单不存在');
        $transform = new \App\Transforms\Order('user_detail');
        return $this->Success([
            'detail' => $transform->transform($order),
            'extends' => $transform->getExtends([
                'statusList' => \App\Models\Order::statusList,
                'channelList' => \App\Models\Order::Channel_List,
            ]),
        ]);
    }
}
