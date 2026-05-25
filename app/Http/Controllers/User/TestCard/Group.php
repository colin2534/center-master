<?php

namespace App\Http\Controllers\User\TestCard;

use App\Http\Controllers\Controller;
use App\Models\TestCardGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class Group extends Controller
{
    /**
     * 获取用户测评卡分组列表
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $perPage = $request->input('per_page', 20);

        $query = TestCardGroup::where('user_id', $user->id)
            ->orderBy('id', 'desc')
            ->paginate($perPage);

        return $this->transform($query, function ($group) {
            return [
                'id' => $group->id,
                'user_id' => $group->user_id,
                'note' => $group->note,
                'created_at' => $group->created_at?->toDateTimeString(),
                'updated_at' => $group->updated_at?->toDateTimeString(),
            ];
        });
    }

    /**
     * 创建测评卡分组
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user('web');

        // 验证请求参数
        $validator = Validator::make($request->all(), [
            'note' => 'required|string|max:255',
        ], [
            'note.required' => '备注信息不能为空',
            'note.string' => '备注信息必须是字符串',
            'note.max' => '备注信息不能超过 255 个字符',
        ]);

        if ($validator->fails()) {
            return $this->Error($validator->errors()->first());
        }

        try {
            $group = TestCardGroup::create([
                'user_id' => $user->id,
                'note' => $request->input('note'),
            ]);

            return $this->Success([
                'id' => $group->id,
                'note' => $group->note,
                'created_at' => $group->created_at->toDateTimeString(),
            ], '创建成功');
        } catch (\Exception $e) {
            return $this->Error('创建失败：'.$e->getMessage());
        }
    }

    /**
     * 修改测评卡分组备注
     */
    public function updateNote(Request $request, TestCardGroup $group): JsonResponse
    {
        $user = $request->user('web');

        // 验证分组是否属于当前用户
        if ($group->user_id !== $user->id) {
            return $this->Error('无权操作该分组');
        }

        // 验证请求参数
        $validator = Validator::make($request->all(), [
            'note' => 'required|string|max:255',
        ], [
            'note.required' => '备注信息不能为空',
            'note.string' => '备注信息必须是字符串',
            'note.max' => '备注信息不能超过 255 个字符',
        ]);

        if ($validator->fails()) {
            return $this->Error($validator->errors()->first());
        }

        try {
            $group->note = $request->input('note');
            $group->save();

            return $this->Success([
                'id' => $group->id,
                'note' => $group->note,
                'updated_at' => $group->updated_at->toDateTimeString(),
            ], '修改成功');
        } catch (\Exception $e) {
            return $this->Error('修改失败：'.$e->getMessage());
        }
    }

    /**
     * 删除测评卡分组
     */
    public function destroy(Request $request, TestCardGroup $group): JsonResponse
    {
        $user = $request->user('web');

        // 验证分组是否属于当前用户
        if ($group->user_id !== $user->id) {
            return $this->Error('无权操作该分组');
        }

        try {
            $group->delete();

            return $this->Success(null, '删除成功');
        } catch (\Exception $e) {
            return $this->Error('删除失败：'.$e->getMessage());
        }
    }
}
