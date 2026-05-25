<?php

return [
    'require_timeout' => 1800, // AI请求大模型统一超时时间，一般半小时怎么都够了
    // 模型配置参数
    'model' => [
        'qianwen' => [ // 阿里QianWen模型
            'model' => 'deepseek-r1',
            'temperature' => .7, // 内容相关性，数字越小越发散，越大关联性越强。取值：0 - 2
            'enable_thinking' => false, // 深度思考开关
            'token' => 'sk-89b5ccaca22e4de3bb2a9fcee58fa3b6',
            'model_list' => [
                'deepseek-r1' => [
                    'url' => 'https://dashscope.aliyuncs.com/api/v1/services/aigc/text-generation/generation',
                    'name' => 'deepseek-r1',
                    'type' => 'text',
                ],
                'qwen3.6-plus' => [
                    'url' => 'https://dashscope.aliyuncs.com/api/v1/services/aigc/multimodal-generation/generation',
                    'name' => 'qwen3.6-plus',
                    'type' => 'multimodal',
                ],
            ],
        ],
    ],
    // AI角色配置
    'role' => [
        'default' => [
            'enable' => true,
            'name' => '即时诊断专家',
            'detail' => '擅长快速分析学生的学习问题（读取档案内全部资料）',
            'class' => '\App\Services\Archive\Role\DefaultRole',
        ],
        'anps' => [
            'enable' => false,
            'name' => 'ANPS报告解读分析',
            'detail' => '青少年学习潜能测评报告解读分析',
            'class' => '\App\Services\Archive\Role\ReportANPS',
        ],
        'ascp' => [
            'enable' => true,
            'name' => 'MMPI和CSQ快速洞察',
            'detail' => '青少年生涯发展综合素质测评解读分析',
            'class' => '\App\Services\Archive\Role\ReportASCP',
        ],
    ],
];
