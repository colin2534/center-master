<?php

namespace App\Http\Controllers\User\Archive;

use App\Models\Archive;
use App\Models\ArchiveData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArchiveDataController extends Controller
{
    /**
     * 获取资料列表
     */
    public function index(Request $request, Archive $archive): JsonResponse
    {
        return $this->Success([
            'list' => $archive->datas()->orderBy('id', 'desc')->get()->map(function (ArchiveData $data) {
                return [
                    'id' => $data->id,
                    'type' => $data->type,
                    'type_name' => ArchiveData::getTypeName($data->type),
                    'name' => $data->name,
                    'expired' => $data->expired,
                    'created_at' => $data->created_at?->format(DATE_W3C),
                    'updated_at' => $data->updated_at?->format(DATE_W3C),
                ];
            }),
        ]);
    }
    /**
     * 获取资料详情
     */
    public function show(Request $request, ArchiveData $data): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($data->archive->user_id != $user->id) {
            return $this->Error('资料不存在');
        }

        return $this->Success([
            'id' => $data->id,
            'archive_id' => $data->archive_id,
            'type' => $data->type,
            'type_name' => ArchiveData::getTypeName($data->type),
            'name' => $data->name,
            'text' => $data->text,
            'custom_prompt' => $data->custom_prompt,
            'expired' => $data->expired,
            'ext_status' => $data->ext_status,
            'ext_data' => $data->ext_data,
            'created_at' => $data->created_at?->format(DATE_W3C),
            'updated_at' => $data->updated_at?->format(DATE_W3C),
        ]);
    }

    /**
     * 创建资料
     */
    public function store(Request $request, Archive $archive): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($archive->user_id != $user->id) {
            return $this->Error('档案不存在');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'text' => 'nullable|string',
            'custom_prompt' => 'nullable|string',
        ], [
            'name.required' => '资料名称不能为空',
            'name.max' => '资料名称不能超过255个字符',
        ]);

        $data = new ArchiveData();
        $data->archive_id = $archive->id;
        $data->type = ArchiveData::TYPE_CUSTOM;
        $data->name = $validated['name'];
        $data->text = $validated['text'] ?? '';
        $data->custom_prompt = $validated['custom_prompt'] ?? '';
        $data->expired = false;
        $data->save();

        // 更新档案资料数量
        $archive->data = $archive->datas()->count();
        $archive->save();

        return $this->Success([
            'id' => $data->id,
            'name' => $data->name,
        ], '创建成功');
    }

    /**
     * 更新资料
     */
    public function update(Request $request, ArchiveData $data): JsonResponse
    {
        $user = $request->user('web');
        $d = $request->json()->all();

        // 确保属于当前用户
        if ($data->archive->user_id != $user->id) {
            return $this->Error('资料不存在');
        }

        if (array_key_exists('name', $d)) {
            if (mb_strlen($d['name']) > 255) {
                return $this->Error('资料名称过长');
            }
            $data->name = $d['name'];
        }
        if (array_key_exists('text', $d)) {
            $data->text = $d['text'];
        }
        if (array_key_exists('custom_prompt', $d)) {
            $data->custom_prompt = $d['custom_prompt'];
        }
        if (array_key_exists('expired', $d)) {
            $data->expired = $d['expired'];
        }
        $data->save();

        return $this->Success([
            'id' => $data->id,
            'name' => $data->name,
        ], '更新成功');
    }

    /**
     * 删除资料
     */
    public function destroy(Request $request, ArchiveData $data): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($data->archive->user_id != $user->id) {
            return $this->Error('资料不存在');
        }

        $archive = $data->archive;

        // 删除资料
        $data->delete();

        // 更新档案资料数量
        $archive->data = $archive->datas()->count();
        $archive->save();

        return $this->Success([], '删除成功');
    }
}
