<?php

namespace App\Services\Workflow\Handlers;

use Illuminate\Http\Request;

/**
 * 图片创建工作流处理器 (兼容文生图 & 形象照图生图)
 */
class ImageCreateHandler extends BaseHandler
{
    /**
     * 🚀 新增：在发给 Coze 前，拦截处理文件上传并清洗脏数据
     */
    public function prepareInput(array $inputData, Request $request): array
    {
        // 1. 处理形象照的底图上传 (GenRolePicture 工作流)
        if ($request->hasFile('user_picture')) {
            $inputData['img'] = $this->uploadToPublicUrl($request->file('user_picture'));
        } elseif (isset($inputData['user_picture']) && is_array($inputData['user_picture'])) {
            // 防御前端空数组 [] 引发的 4000 报错
            $inputData['img'] = '';
        }

        // 2. 清理掉原始的文件对象，防止发给 Coze 引发异常
        unset($inputData['user_picture']);

        return $inputData;
    }

    /**
     * 验证输入数据 (做了兼容性升级)
     */
    public function validateInput(array $inputData): bool
    {
        // 兼容处理：文生图需要 prompt，形象照需要 img
        $hasPrompt = isset($inputData['prompt']) && strlen($inputData['prompt']) >= 5;
        $hasImg = !empty($inputData['img']);

        if (!$hasPrompt && !$hasImg) {
            throw new \InvalidArgumentException('图片生成必须提供 [提示词(不少于5字)] 或上传 [个人照片]');
        }

        if (isset($inputData['style']) && !in_array($inputData['style'], ['realistic', 'anime', 'cartoon', 'oil_painting'])) {
            throw new \InvalidArgumentException('不支持的图片风格');
        }

        return true;
    }

    /**
     * 解析 Coze 返回的原始 JSON 结果 (完全保留你的原有神级逻辑)
     */
    public function parseOutput(array $rawOutput): array
    {
        try {
            $result = [
                'url' => '',
                'raw_output' => $rawOutput,
                'parsed_at' => now()->format(DATE_W3C)
            ];

            $outputStr = $rawOutput['output'] ?? '';
            if (empty($outputStr)) return $result;

            $layer1 = json_decode($outputStr, true);
            if (!is_array($layer1) || empty($layer1['Output'])) return $result;

            $layer2 = json_decode($layer1['Output'], true);
            if (!is_array($layer2) || empty($layer2['output'])) return $result;

            $result['url'] = $layer2['output'];
            return $result;

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('ImageCreateHandler 解析 JSON 失败: ' . $e->getMessage());
            return [
                'url' => '',
                'raw_output' => $rawOutput,
                'parsed_at' => now()->format(DATE_W3C)
            ];
        }
    }
}
