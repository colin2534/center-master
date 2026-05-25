<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\TestCard;
use App\Models\TestGoods;
use App\Models\User;
use App\Services\CacheKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class Index extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $cache = Cache::remember(CacheKey::UserIndexDataCache.$user->id, 300, function () use ($user) {
            return [
                'testcard' => $this->count_testcard($user),
            ];
        });
        return $this->Success($cache);
    }

    /**
     * 统计测评卡数量
     * @param User $user
     * @return array
     */
    protected function count_testcard(User $user): array
    {
        $all = [];
        // 查询总数
        $q1 = TestCard::query()
            ->where('user_id', $user->id)
            ->selectRaw('goods_id, COUNT(*) as count')
            ->groupBy('goods_id')
            ->get();
        foreach ($q1 as $item) {
            // 查询已使用
            $use = TestCard::query()
                ->where('user_id', $user->id)
                ->where('goods_id', $item->goods_id)
                ->whereJsonLength('user_info', '>', 0)
                ->count();
            $goods = TestGoods::find($item->goods_id);
            $add = [
                'goods_id' => $item->goods_id,
                'goods_name' => $goods?->name ?? '未知测评卡',
                'count' => $item->count,
                'use' => $use,
            ];
            $all[] = $add;
        }

        return $all;
    }
}
