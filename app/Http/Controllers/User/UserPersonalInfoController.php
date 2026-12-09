<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\UserPersonalInfo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class UserPersonalInfoController extends Controller
{
    public function productKnowledge()
    {
        $path = 'knowledge/nuodun-product-2.1.md';
        abort_unless(config('app.internal_brand') && Storage::disk('local')->exists($path), 404);
        return $this->Success(['content' => Storage::disk('local')->get($path)]);
    }
    /**
     * 1. 获取用户的个性化知识库列表
     */
    public function index(Request $request)
    {
        app(\App\Services\Workflow\DefaultProductAssets::class)->ensureFor((int) Auth::id());
        // 查出当前登录用户的所有信息，按最新时间排序
        $list = UserPersonalInfo::where('user_id', Auth::id())
            ->orderBy('id', 'desc')
            ->get();

        // 🚨 严格执行规范：使用基类统一响应格式
        return $this->Success($list, '获取成功');
    }

    /**
     * 2. 新增或更新个性化信息
     */
    public function save(Request $request)
    {
        $user = Auth::user();
        $data = $request->validate([
            'type'    => 'required|in:全景信息,核心母题',
            'content' => 'required|string',
            'title'   => 'nullable|string',
        ]);

        // 🚨 自动识别：存在则更新，不存在则创建
        $info = \App\Models\UserPersonalInfo::updateOrCreate(
            ['user_id' => $user->id, 'type' => $data['type']],
            [
                'content' => $data['content'],
                'title'   => $data['title'] ?? ($data['type'] . '资产')
            ]
        );

        return response()->json(['status' => 'success', 'data' => $info]);
    }

    /**
     * 3. 删除个性化信息
     */
    public function delete(Request $request)
    {
        $request->validate([
            'id' => 'required|integer'
        ]);

        // 🚨 关键：加上 user_id 条件，防止恶意删除他人数据
        $deleted = UserPersonalInfo::where('id', $request->input('id'))
            ->where('user_id', Auth::id())
            ->delete();

        if (!$deleted) {
            return $this->Error('删除失败或记录不存在', 404);
        }

        return $this->Success([], '删除成功');
    }
}
