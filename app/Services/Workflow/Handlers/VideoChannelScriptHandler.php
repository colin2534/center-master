<?php

namespace App\Services\Workflow\Handlers;

class VideoChannelScriptHandler extends BaseHandler
{
    /**
     * 专属输入校验：专门校验映射后的数据
     */
    public function validateInput(array $inputData): void
    {
        // 🚀 注意：因为此时数据已经被映射过了，所以我们直接检查 Coze 需要的字段名 'xuanti'
        if (empty($inputData['xuanti'])) {
            throw new \Exception('生成视频号文案需要提供选题(xuanti)');
        }
    }
}
