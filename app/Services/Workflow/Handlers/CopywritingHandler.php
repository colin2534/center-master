<?php

namespace App\Services\Workflow\Handlers;

class CopywritingHandler
{
    /**
     * 解析 Coze 文案工作流返回的数据
     */
    public static function parseOutput(array $rawOutput): array
    {
        // 1. 获取 Coze 节点输出的原始字符串
        $text = $rawOutput['output'] ?? '';

        // 2. 解开第一层 JSON (剥开 Coze 的外壳)
        $layer1 = json_decode($text, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($layer1)) {

            // 3. 应对双层套娃：检查是不是存在大写的 "Output" 并且它还是个字符串
            if (isset($layer1['Output']) && is_string($layer1['Output'])) {
                // 解开第二层 JSON (这里 PHP 会自动消除所有 \" 和 \n 的转义)
                $layer2 = json_decode($layer1['Output'], true);

                if (json_last_error() === JSON_ERROR_NONE && is_array($layer2)) {
                    // 成功拿到最里面的 output1
                    $text = $layer2['output1'] ?? $layer2['output'] ?? $layer1['Output'];
                } else {
                    $text = $layer1['Output'];
                }
            }
            // 兼容没有双层嵌套的直接输出情况
            elseif (isset($layer1['output1'])) {
                $text = $layer1['output1'];
            } elseif (isset($layer1['output'])) {
                $text = $layer1['output'];
            } elseif (isset($layer1['text'])) {
                $text = $layer1['text'];
            }
        }

        // 4. 安全清洗：去掉可能被大模型额外包裹的 ```html 标记
        $text = preg_replace('/^```html\s*/i', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);

        return [
            // 经过双层 json_decode 后，这里输出的就是你想要的绝对纯净的 <section> 代码
            'content' => trim($text)
        ];
    }
}
