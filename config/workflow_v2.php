<?php
return [
    /**
     * 工作流类型配置
     * workflow_type: int => array{
     *     'name': string, // 工作流名称
     *     'class': string, // 扩展类名
     *     'config': array // 扩展类需要的配置参数
     * }
     */
    'workflow' => [
        1 => [
            'name' => '图片生成',
            'class' => '\App\Services\WorkFlowV2\Events\CreateImage',
            'config' => [
                'token' => 'sat_nBdzH0cTYSa7jQpxJivzy6xAY6QWgRFxWRv11Xz4PdzKraonDIhTfwmMZmd7UW8L',
                'workflow_id' => '7616253702165266475',
            ],
        ],
    ],
];
