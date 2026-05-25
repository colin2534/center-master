<?php

namespace App\Http\Controllers\User\TestCard;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\User;
use App\Services\Attachment as AttachmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class Setting extends Controller
{
    /**
     * 获取用户测评卡设置
     */
    public function get(Request $request): JsonResponse
    {
        $user = $request->user('web');

        return $this->Success([
            'testcard_logo_file_id' => $user->testcard_logo_file_id,
            'testcard_info_form' => $user->testcard_info_form ?? [],
            'logo_url' => $user->testcard_logo_file_id ? Attachment::find($user->testcard_logo_file_id)?->getPublicPath(true) : null,
        ]);
    }

    /**
     * 上传/替换 logo 图片
     */
    public function uploadLogo(Request $request): JsonResponse
    {
        $user = $request->user('web');

        // 验证上传的文件
        $validator = Validator::make($request->all(), [
            'file' => 'required|image',
        ], [
            'file.required' => '请选择要上传的图片',
            'file.image' => '只能上传图片文件',
        ]);

        if ($validator->fails()) {
            return $this->Error($validator->errors()->first());
        }

        /** @var \Illuminate\Http\UploadedFile $file */
        $file = $request->file('file');

        try {
            // 保存新图片，自动缩放到 800×300px
            $newAttachment = AttachmentService::saveImage(
                file: $file,
                max_width: 800,
                max_height: 300,
                user_id: $user->id,
            );

            // 如果已有旧 logo，删除旧文件
            if ($user->testcard_logo_file_id) {
                $oldAttachment = Attachment::find($user->testcard_logo_file_id);
                if ($oldAttachment) {
                    $oldAttachment->deleteAttachment();
                }
            }

            // 更新用户记录
            $user->testcard_logo_file_id = $newAttachment->id;
            $user->save();

            return $this->Success([
                'file_id' => $newAttachment->id,
                'url' => $newAttachment->getPublicPath(true),
            ], '上传成功');
        } catch (\Exception $e) {
            return $this->Error('上传失败：'.$e->getMessage());
        }
    }

    /**
     * 删除 logo
     */
    public function deleteLogo(Request $request): JsonResponse
    {
        $user = $request->user('web');

        if ($user->testcard_logo_file_id) {
            $oldAttachment = Attachment::find($user->testcard_logo_file_id);
            if ($oldAttachment) {
                $oldAttachment->deleteAttachment();
            }
            $user->testcard_logo_file_id = null;
            $user->save();
        }

        return $this->Success(null, '删除成功');
    }

    /**
     * 保存自定义问卷表单
     */
    public function saveInfoForm(Request $request): JsonResponse
    {
        $user = $request->user('web');

        // 验证请求参数
        $validator = Validator::make($request->all(), [
            'form' => 'required|array',
        ], [
            'form.required' => '请提供表单数据',
            'form.array' => '表单数据格式错误',
        ]);

        if ($validator->fails()) {
            return $this->Error($validator->errors()->first());
        }

        $form = $request->input('form');

        // 验证每个表单项的结构
        foreach ($form as $index => $item) {
            if (!isset($item['type']) || !in_array($item['type'], ['text', 'radio', 'checkbox'])) {
                return $this->Error('第'.($index + 1).'个表单项的 type 字段错误，只能是 text、radio 或 checkbox');
            }
            if (!isset($item['name']) || empty($item['name'])) {
                return $this->Error('第'.($index + 1).'个表单项的 name 字段不能为空');
            }
            if (!isset($item['required']) || !is_bool($item['required'])) {
                return $this->Error('第'.($index + 1).'个表单项的 required 字段必须是布尔值');
            }
            // 单选和多选需要 options
            if (in_array($item['type'], ['radio', 'checkbox']) && !isset($item['options'])) {
                return $this->Error('第'.($index + 1).'个表单项是'.$item['type'].'类型，需要提供 options');
            }
            if (in_array($item['type'], ['radio', 'checkbox']) && !is_array($item['options'])) {
                return $this->Error('第'.($index + 1).'个表单项的 options 必须是数组');
            }
        }

        // 保存表单数据
        $user->testcard_info_form = $form;
        $user->save();

        return $this->Success([
            'form' => $form,
        ], '保存成功');
    }
}
