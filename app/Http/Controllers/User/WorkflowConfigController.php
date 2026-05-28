<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class WorkflowConfigController extends Controller
{
    /**
     * 获取前端展示所需的工作流配置列表（已脱敏处理）
     */
    public function index(Request $request)
    {
        // 1. 读取你刚刚配置好的 config/center/workflow.php 文件
        $workflows = config('center.workflow', []);

        $safeConfig = [];

        // 2. 循环遍历，剥离敏感信息 (workflow_id, handler_class)，只下发前端渲染需要的字段
        foreach ($workflows as $key => $item) {
            $provider = (string) ($item['provider'] ?? '');
            $isYunwuProvider = str_starts_with($provider, 'yunwu_');
            $safeConfig[$key] = [
                'name'             => $item['name'] ?? '',
                'desc'             => $item['desc'] ?? '',
                'cover'            => $item['cover'] ?? '',
                'icon'             => $item['icon'] ?? '',
                // 🚨 核心修复：把 category 字段暴露给前端，供前端按路由参数过滤卡片！
                'category'         => $item['category'] ?? 'uncategorized',
                'group_name'       => $item['group_name'] ?? '',  // 🚨 新增：暴露分组名称
                'input_component'  => $item['input_component'] ?? '',
                'output_component' => $item['output_component'] ?? '',
                'base_fee'         => $item['base_fee'] ?? 0,
                'is_fixed_fee'     => $isYunwuProvider ? false : ($item['is_fixed_fee'] ?? false),
                'is_vip'           => $item['is_vip'] ?? false,
            ];
        }

        // 3. 返回标准的 JSON 响应给 Vue 前端
        return response()->json([
            'code' => 200,
            'msg'  => 'success',
            'data' => $safeConfig
        ]);
    }
}
