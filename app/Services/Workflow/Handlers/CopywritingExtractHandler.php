<?php

namespace App\Services\Workflow\Handlers;

class CopywritingExtractHandler extends BaseHandler
{
    /**
     * 专属的输入校验规则：只管文案提取，绝不影响别人
     */
    public function validateInput(array $inputData): void
    {
        // 核心：只检查 link 是否存在
        if (empty($inputData['link'])) {
            throw new \Exception('请提供需要提取的视频或文章链接');
        }
    }

    // 如果这个业务有特殊的输出解析逻辑，你可以像原来一样写 parseOutput。
    // 如果没有，直接留空，它会自动继承 BaseHandler 里的默认方法。
}
