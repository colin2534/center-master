<?php
namespace App\Http\Controllers\User\TestCard;

use App\Http\Controllers\Controller;
use App\Models\TestCard;
use App\Models\TestCardGroup;
use App\Models\TestGoods;
use App\Services\TestServerApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class Query extends Controller
{
    /**
     * 查询测评卡列表
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('web');

        // 获取查询参数
        $id = $request->input('id');
        $group_id = $request->input('group_id');

        // 构建查询
        $query = TestCard::query()->where('user_id', $user->id);

        if (!empty($id)) $query->where('id', $id);
        if (!empty($group_id)) $query->where('group_id', $group_id);

        // 分页查询
        $paginator = $query->orderBy('id', 'desc')->paginate(50);

        $goodsCache = [];
        $groupCache = [];
        return $this->transform($paginator, function ($card) use (&$goodsCache, &$groupCache) {
            if (empty($goodsCache[$card->goods_id])) {
                $goodsCache[$card->goods_id] = TestGoods::find($card->goods_id);
            }
            if (empty($groupCache[$card->group_id])) {
                $groupCache[$card->group_id] = TestCardGroup::find($card->group_id);
            }

            return [
                'id' => $card->id,
                'password' => $card->password,
                'user_id' => $card->user_id,
                'view_report' => $card->view_report,
                'goods_id' => $card->goods_id,
                'goods_name' => $goodsCache[$card->goods_id]->name ?? null,
                'goods_version' => $card->goods_version,
                'api_test_id' => $card->api_test_id,
                'api_report_id' => $card->api_report_id,
                'test_finish' => $card->test_finish,
                'report_finish' => $card->report_finish,
                'note' => $card->note,
                'group_id' => $card->group_id,
                'group_name' => mb_substr($groupCache[$card->group_id]?->note, 0, 30) ?? null,
                'expired_at' => $card->expired_at?->format(DATE_W3C),
                'created_at' => $card->created_at?->format(DATE_W3C),
                'updated_at' => $card->updated_at?->format(DATE_W3C),
            ];
        });
    }

    /**
     * 获取测评卡详细信息
     */
    public function detail(Request $request, TestCard $card): JsonResponse
    {
        $user = $request->user('web');
        // 确保属于当前用户
        if ($card->user_id != $user->id) {
            return $this->Error('测评卡不存在');
        }

        // 获取商品信息
        $goods = TestGoods::find($card->goods_id);

        // 返回所有字段（除了 remember_token）
        return $this->Success([
            'id' => $card->id,
            'password' => $card->password,
            'user_id' => $card->user_id,
            'view_report' => $card->view_report,
            'goods_id' => $card->goods_id,
            'goods_name' => $goods?->name ?? null,
            'goods_version' => $card->goods_version,
            'api_test_id' => $card->api_test_id,
            'api_report_id' => $card->api_report_id,
            'test_finish' => $card->test_finish,
            'report_finish' => $card->report_finish,
            'user_info' => $card->user_info,
            'exchange_log' => $card->exchange_log,
            'note' => $card->note,
            'expired_at' => $card->expired_at?->format(DATE_W3C),
            'created_at' => $card->created_at?->format(DATE_W3C),
            'updated_at' => $card->updated_at?->format(DATE_W3C),
        ]);
    }

    /**
     * 修改测评卡备注
     */
    public function updateNote(Request $request, TestCard $card): JsonResponse
    {
        $user = $request->user('web');
        // 确保属于当前用户
        if ($card->user_id != $user->id) {
            return $this->Error('测评卡不存在');
        }

        $validated = $request->validate([
            'note' => 'nullable|string|max:522',
        ], [
            'note.max' => '备注信息不能超过 522 个字符',
        ]);

        $card->note = $validated['note'];
        $card->save();

        return $this->Success([
            'note' => $card->note,
        ], '修改成功');
    }

    /**
     * 重置测评卡密码
     */
    public function resetPassword(Request $request, TestCard $card): JsonResponse
    {
        $user = $request->user('web');
        // 确保属于当前用户
        if ($card->user_id != $user->id) {
            return $this->Error('测评卡不存在');
        }

        // 生成新的 6 位数字密码
        $newPassword = str_pad(mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $card->password = $newPassword;
        $card->save();

        return $this->Success([
            'password' => $newPassword,
        ], '密码重置成功');
    }

    /**
     * 修改查看报告权限
     */
    public function toggleViewReport(Request $request, TestCard $card): JsonResponse
    {
        $user = $request->user('web');
        // 确保属于当前用户
        if ($card->user_id != $user->id) {
            return $this->Error('测评卡不存在');
        }

        $validated = $request->validate([
            'view_report' => 'required|boolean',
        ]);

        $card->view_report = $validated['view_report'];
        $card->save();

        return $this->Success([
            'view_report' => $card->view_report,
        ], '修改成功');
    }
    public function getReportUrl(Request $request, TestCard $card): JsonResponse
    {
        $user = $request->user('web');
        // 确保属于当前用户
        if ($card->user_id != $user->id) {
            return $this->Error('测评卡不存在');
        }
        if (!$card->report_finish) {
            return $this->Error('未生成测评报告，无法查看');
        }

        $api = new TestServerApi();
        return $this->Success([
            'url' => $api->report($card->api_report_id)
        ]);
    }

    /**
     * 批量添加测评卡到分组
     */
    public function addToGroup(Request $request): JsonResponse
    {
        $user = $request->user('web');

        $validated = $request->validate([
            'card_ids' => 'required|array|min:1',
            'card_ids.*' => 'required|integer|exists:test_cards,id',
            'group_id' => 'required|integer|exists:test_card_groups,id',
        ], [
            'card_ids.required' => '请选择要添加的测评卡',
            'card_ids.array' => '测评卡 ID 必须是数组',
            'card_ids.min' => '至少选择一张测评卡',
            'group_id.required' => '分组 ID 不能为空',
            'group_id.integer' => '分组 ID 必须是整数',
            'group_id.exists' => '分组不存在',
        ]);

        $group_id = $validated['group_id'];
        $cardIds = $validated['card_ids'];
        $group = TestCardGroup::find($group_id);
        if (!$group || $group->user_id != $user->id) return $this->Error('分组不存在');

        // 验证所有测评卡都属于当前用户
        $count = TestCard::where('user_id', $user->id)
            ->whereIn('id', $cardIds)
            ->count();

        if ($count !== count($cardIds)) {
            return $this->Error('部分测评卡不存在或不属于当前用户');
        }

        // 批量更新
        TestCard::whereIn('id', $cardIds)
            ->update(['group_id' => $group_id]);

        return $this->Success([
            'updated_count' => count($cardIds),
        ], '添加成功');
    }
}
