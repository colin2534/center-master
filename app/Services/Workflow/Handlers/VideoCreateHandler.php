<?php

namespace App\Services\Workflow\Handlers;

use Illuminate\Http\Request;

class VideoCreateHandler extends BaseHandler
{
    public function prepareInput(array $inputData, Request $request): array
    {
        // 1. 处理 BGM 附件
        if ($request->hasFile('bgm_file')) {
            $inputData['bgm'] = $this->uploadToPublicUrl($request->file('bgm_file'), 'bgm_file');
        } else {
            $inputData['bgm'] = ''; // 没传文件，老老实实给空字符串
        }

        // 2. 处理 Logo 附件
        if ($request->hasFile('logo_file')) {
            $inputData['logo'] = $this->uploadToPublicUrl($request->file('logo_file'), 'logo_file');
        } else {
            $inputData['logo'] = '';
        }

        // 3. 卸载物理对象，防止污染
        unset($inputData['bgm_file'], $inputData['logo_file']);

        // 4. 🚀 调用父类的终极净化器，扫除一切可能残留的 `null` 或 `[]`
        return $this->sanitizeForCoze($inputData);
    }
}
