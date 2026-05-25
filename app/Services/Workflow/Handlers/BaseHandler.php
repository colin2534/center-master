<?php

namespace App\Services\Workflow\Handlers;

use Illuminate\Http\UploadedFile;
use Illuminate\Http\Request;
use Exception;
use App\Services\Attachment;
use App\Models\Attachment as AttachmentModel;

abstract class BaseHandler
{
    protected array $attachmentIds = [];

    /**
     * 默认的参数准备方法（子类可重写）
     */
    public function prepareInput(array $inputData, Request $request): array
    {
        return $this->sanitizeForCoze($inputData);
    }

    public function getAttachmentIds(): array
    {
        return $this->attachmentIds;
    }

    /**
     * 🚀 通用数据清洗：终极脏数据防御墙
     * 确保绝对没有 空数组[]、null 或 无法解析的对象 泄露给 Coze
     */
    /**
     * 🚀 通用数据清洗：智能类型识别 & 终极脏数据防御墙
     */
    protected function sanitizeForCoze(array $data): array
    {
        $sanitized = [];
        foreach ($data as $key => $value) {
            // 1. 拦截空数组和对象
            if (is_array($value) || is_object($value)) {
                if (!empty((array)$value)) {
                    $sanitized[$key] = json_encode($value, JSON_UNESCAPED_UNICODE);
                }
                continue; // 空的直接丢弃
            }

            // 2. 拦截 null
            if (is_null($value)) {
                continue; // null 直接丢弃
            }

            // 3. 🚀 核心修复：智能恢复布尔值，拒绝无脑转字符串
            if ($value === 'true') {
                $sanitized[$key] = true;   // 还原为真实的 Boolean
            } elseif ($value === 'false') {
                $sanitized[$key] = false;  // 还原为真实的 Boolean
            } elseif ($value === '') {
                // 🚀 核心防御：如果值为空字符串，直接剔除不要发给 Coze！
                // 因为把 "" 发给布尔值、数字或 URL 节点必报错。
                // 不发这个参数，Coze 就会乖乖使用云端工作流里设置的“默认值”。
                continue;
            } else {
                // 保持原样（数字还是数字，文本还是文本）
                $sanitized[$key] = $value;
            }
        }
        return $sanitized;
    }

    /**
     * 通用附件上传引擎
     */
    protected function uploadToPublicUrl(UploadedFile $file, string $formKey = ''): string
    {
        try {
            $userId = auth()->id() ?? 0;

            $attachment = Attachment::save(
                'upload_file',
                $file,
                AttachmentModel::DISK_DEFAULT,
                AttachmentModel::CLASS_TMP,
                $userId
            );

            $attachment->file_class = 'upload_file';
            $attachment->save();

            if ($formKey) {
                $this->attachmentIds[$formKey] = $attachment->id;
            } else {
                $this->attachmentIds[] = $attachment->id;
            }

            return $attachment->getPublicPath(true);

        } catch (Exception $e) {
            \Illuminate\Support\Facades\Log::error("工作流附件上传失败: " . $e->getMessage());
            throw new Exception("文件处理失败，请检查文件格式或大小。");
        }
    }
}
