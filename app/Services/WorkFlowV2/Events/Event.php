<?php

namespace App\Services\WorkFlowV2\Events;

use App\Exceptions\RunException;
use App\Models\WorkflowV2;
use Illuminate\Http\Request;

/**
 * workflow_v2
 * 工作流事件
 */
trait Event
{
    /**
     * 用户创建工作流时调用，在此检查用户提交的参数、执行远端工作流
     *
     * @param  int  $workflow_type  // 调用的工作流类型
     * @param  array  $configItem  // 该工作流类型的配置
     * @param  array  $input_data  // 需要保存的用户输入数据
     * @return string 远端工作流唯一执行编号
     *
     * @throws RunException
     */
    abstract public static function Create(int $workflow_type, array $configItem, Request $request, array &$input_data): string;

    /**
     * 检查远端执行状态，事务内执行
     *
     * @param  array  $configItem  工作流类型配置参数
     * @return array{
     *     'status': int, // 执行结果
     *     'output_data': array // 执行结果数据
     * }
     */
    abstract public static function Check(WorkflowV2 $workflow, array $configItem): array;

    /**
     * 获取应扣费积分，事务内执行
     *
     * @param  array  $configItem  // 该工作流类型的配置
     */
    abstract public static function Deduction(WorkflowV2 $workflow, array $configItem): void;

    /**
     * 将工作流数据转换到前端需要的数据
     *
     * @param  string  $action_type  转换给谁看：user_list=用户端展示列表，user_detail=用户端展示详细，admin_list=管理端展示列表，admin_detail=管理端展示详细
     */
    abstract public static function transform(string $action_type, WorkflowV2 $workflow, array &$return): void;
}
