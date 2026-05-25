<?php

namespace App\Services\Workflow;

/**
 * 工作流处理器接口
 *
 * 所有的 handler_class 必须实现此接口
 */
interface WorkflowHandlerInterface
{
    /**
     * 提交表单时，检查参数是否符合当前工作流要求
     */
    public function validateInput(array $inputData): bool;

    /**
     * 工作流执行完成后，对读取到的底层原始结果进行清洗和解析
     */
    public function parseOutput(array $rawOutput): array;
}
