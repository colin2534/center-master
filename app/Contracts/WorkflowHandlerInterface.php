<?php

namespace App\Contracts;

interface WorkflowHandlerInterface
{
    /**
     * 校验前端传入的 input_data
     */
    public function validateInput(array $inputData): bool;

    /**
     * 🚨 修复 1：参数类型从 string 改为 array，适配 Coze 解码后的数据
     * 解析 Coze 返回的原始 JSON 结果
     */
    public function parseOutput(array $rawOutput): array;
}
