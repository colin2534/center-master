<?php

namespace App\Http\Controllers\User\Archive;

use App\Models\Archive;
use App\Models\ArchiveAnalyze;
use App\Models\ArchiveData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArchiveController extends Controller
{
    /**
     * 档案列表
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('web');

        // 获取查询参数
        $name = $request->input('name');

        // 构建查询
        $query = Archive::query()->where('user_id', $user->id);

        if (! empty($name)) {
            $query->where('name', 'like', '%'.$name.'%');
        }

        // 分页查询
        $paginator = $query->orderBy('id', 'desc')->paginate(15);

        return $this->transform($paginator, function ($archive) {
            return [
                'id' => $archive->id,
                'name' => $archive->name,
                'count' => $archive->count,
                'data' => $archive->data,
                'analyze_id' => $archive->analyze_id,
                'message_id' => $archive->message_id,
                'created_at' => $archive->created_at?->format(DATE_W3C),
                'updated_at' => $archive->updated_at?->format(DATE_W3C),
            ];
        });
    }

    /**
     * 创建档案
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user('web');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ], [
            'name.required' => '客户名称不能为空',
            'name.max' => '客户名称不能超过255个字符',
        ]);

        $archive = new Archive;
        $archive->user_id = $user->id;
        $archive->name = $validated['name'];
        $archive->count = 0;
        $archive->data = 0;
        $archive->save();

        return $this->Success([
            'id' => $archive->id,
            'name' => $archive->name,
        ], '创建成功');
    }

    /**
     * 获取档案详情
     */
    public function show(Request $request, Archive $archive): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($archive->user_id != $user->id) {
            return $this->Error('档案不存在');
        }

        // 加载关联数据
        $archive->load(['datas', 'currentAnalyze']);

        $return = [
            // 档案信息
            'archive' => [
                'id' => $archive->id,
                'name' => $archive->name, // 客户名称
                'count' => $archive->count, // 咨询次数
                'data' => $archive->data, // 该档案已录入多少份资料
                'analyze_id' => $archive->analyze_id, // 正在进行的咨询记录编号
                'message_id' => $archive->message_id, // 正在进行的AI对话编号
                'message_history' => $archive->message_history ?: [], // 历史AI对话编号
                'created_at' => $archive->created_at?->format(DATE_W3C),
                'updated_at' => $archive->updated_at?->format(DATE_W3C),
            ],
            // AI对话角色列表
            'role' => [],
            'data_type_list' => ArchiveData::All_Types,
        ];

        foreach (config('archive.role') as $key => $item) {
            if ($item['enable']) {
                $return['role'][] = [
                    'key' => $key, // 角色key
                    'name' => $item['name'], // 角色名
                    'detail' => $item['detail'], // 角色介绍
                ];
            }
        }

        return $this->Success($return);
    }

    /**
     * 更新档案
     */
    public function update(Request $request, Archive $archive): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($archive->user_id != $user->id) {
            return $this->Error('档案不存在');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ], [
            'name.required' => '客户名称不能为空',
            'name.max' => '客户名称不能超过255个字符',
        ]);

        $archive->name = $validated['name'];
        $archive->save();

        return $this->Success([
            'id' => $archive->id,
            'name' => $archive->name,
        ], '更新成功');
    }

    /**
     * 删除档案
     */
    public function destroy(Request $request, Archive $archive): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($archive->user_id != $user->id) {
            return $this->Error('档案不存在');
        }

        // 删除关联数据
        $archive->datas()->delete();
        $archive->analyzes()->delete();
        $archive->message()->delete();

        // 删除档案
        $archive->delete();

        return $this->Success([], '删除成功');
    }

    /**
     * 开始新的咨询
     */
    public function startAnalyze(Request $request, Archive $archive): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($archive->user_id != $user->id) {
            return $this->Error('档案不存在');
        }

        // 检查是否已有进行中的咨询
        if ($archive->analyze_id) {
            return $this->Error('已有进行中的咨询，请先结束当前咨询');
        }

        // 创建新的咨询记录
        $analyze = new ArchiveAnalyze;
        $analyze->archive_id = $archive->id;
        $analyze->solutions_status = ArchiveAnalyze::SOLUTIONS_STATUS_PENDING;
        $analyze->summary_status = 0;
        $analyze->status = ArchiveAnalyze::STATUS_IN_PROGRESS;
        $analyze->save();

        // 更新档案
        $archive->analyze_id = $analyze->id;
        $archive->save();

        return $this->Success([
            'analyze_id' => $analyze->id,
        ], '咨询已开始');
    }

}
