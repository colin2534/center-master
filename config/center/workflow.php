<?php

//这是扣费配置的示例
//return [
//    'workflow' => [
//        // 工作流 A：AI 朋友圈（便宜）
//        'ai_moments' => [
//            'name' => '朋友圈文案',
//            'workflow_id' => '111111',
//            'base_fee' => 5, // 👈 count=1 时，扣 5 算力
//        ],
//
//        // 工作流 B：数字人分身视频（很贵）
//        'digital_human_video' => [
//            'name' => '数字人分身',
//            'workflow_id' => '222222',
//            'base_fee' => 100, // 👈 count=1 时，扣 100 算力
//        ],
//
//        // 工作流 C：纯 Token 计费的小红书爆款（不按次收基础费）
//        'xhs_copywriting' => [
//            'name' => '小红书文案',
//            'workflow_id' => '333333',
//            'base_fee' => 0, // 👈 不收基础次费，纯按 Token 算钱
//            'token_ratio' => 50,
//        ],
//    ]
//];
//具体公式
//Token费用 = ceil(实际Token消耗量 ÷ Token汇率)
//Count费用 = 提取的Count数量 × 基础费用
//最终费用 = Token费用 + Count费用
//示例说明
//以刚才的例子为例：
//Token消耗：46685
//配置：token_ratio = 50，base_fee = 0
//Token费用：ceil(46685 ÷ 50) = ceil(933.7) = 934
//Count费用：0 × 0 = 0
//最终费用：934 + 0 = 934
//计费模式
//系统支持三种计费模式：
//纯Token计费：tokenCost > 0, countCost = 0
//
//纯Count计费：tokenCost = 0, countCost > 0
//
//混合计费：tokenCost > 0, countCost > 0

return [
    // 1元兑换多少算力积分
    'exchange_rate' => 1000,
    'coze_token' => env('COZE_TOKEN'),
    'yunwu' => [
        'api_key' => env('OPENLUX_IMAGE_API_KEY', env('YUNWU_API_KEY')),
        'base_url' => rtrim(env('YUNWU_API_BASE_URL', 'https://api.openlux.ai/v1'), '/'),
        'default_model' => env('YUNWU_DEFAULT_MODEL', 'gpt-5.5'),
        'chat_model' => env('YUNWU_CHAT_MODEL', env('YUNWU_DEFAULT_MODEL', 'gpt-5.5')),
        'image_model' => env('YUNWU_IMAGE_MODEL', 'gpt-image-2'),
        'connect_timeout' => (int) env('YUNWU_CONNECT_TIMEOUT', 20),
        'chat_timeout' => (int) env('YUNWU_CHAT_TIMEOUT', 300),
        'image_timeout' => (int) env('YUNWU_IMAGE_TIMEOUT', 240),
    ],
    'use_order_merchants' => (int)env('WORKFLOW_ORDER_MERCHANT'),

    // 1. 文生视频组
    't2v_test0001' => [
        'name' => '融学成长',
        'desc' => '融学成长模板，输入心理学文案一键生成融学成长同款视频',
        // 🚨 新增：加上 cover 字段，填入你的图片地址（本地路径或公网 URL 都可以）
        'cover' => '/assets/rongxuejiaoyu.png',
        'icon' => '🎬', // 这个可以保留着做备用，万一图片加载失败或者不填 cover 时会显示它
        'category' => 'video',
        'group_name' => '1、文生视频',
        'workflow_id' => '7618064086732128308',
        'input_component' => 'VideoTextToVideoInput',
        'output_component' => 'VideoOutput',
        'base_fee' => 400,
        'token_ratio' => 15,
        'handler_class' => \App\Services\Workflow\Handlers\VideoCreateHandler::class,  // 🚨 注册处理器
        // 🚨 输入映射配置：用户输入 -> Coze 参数（简化版，只映射核心参数）
        'input_mapping' => [
            'fields' => [
                'content' => 'content',       // 用户输入的 content -> Coze 的 content
                'title' => 'title',           // 用户输入的 title -> Coze 的 title（视频标题，最长20字符）
                'shengming' => 'shengming',   // 用户输入的 shengming -> Coze 的 shengming（声明，最长10字符）
                'bgm_file' => 'bgm', // BGM音频文件URL
                'logo_file' => 'logo', // Logo图片文件URL
            ],
            'default_values' => [
                'bgm_file' => '',
                'logo_file' => '',
            ],
        ],
    ],

    't2v_test0002' => [
    'name' => '极简情绪火柴人',
    'desc' => '粗黑马克笔线条极简情绪火柴人线稿插画',
    // 🚨 加上 cover 字段，填入你的图片地址
        'cover' => '/assets/trickman.png',
    'icon' => '🌸',
    'category' => 'video',
    'group_name' => '1、文生视频',
    'workflow_id' => '7621087931516272667',
    'input_component' => 'VideoTextToVideoInput',
    'output_component' => 'VideoOutput',
    // 计费配置（你可以根据实际情况调整）
    'token_ratio' => 15,
    'base_fee' => 300,
    'handler_class' => \App\Services\Workflow\Handlers\VideoCreateHandler::class,  // 🚨 注册处理器
    // 🚨 输入映射配置：用户输入 -> Coze 参数（简化版，只映射核心参数）
        'input_mapping' => [
            'fields' => [
                'content' => 'content',       // 用户输入的 content -> Coze 的 content
                'title' => 'title',           // 用户输入的 title -> Coze 的 title（视频标题，最长20字符）
                'shengming' => 'shengming',   // 用户输入的 shengming -> Coze 的 shengming（声明，最长10字符）
                'bgm_file' => 'bgm', // BGM音频文件URL
                'logo_file' => 'logo', // Logo图片文件URL
            ],
            'default_values' => [
                'bgm_file' => '',
                'logo_file' => '',
            ],
        ],
],

//    't2v_test0003' => [
//    'name' => '像素风演绎',
//    'desc' => '像素风演绎视频模板',
//    // 🚨 加上 cover 字段，填入你的图片地址
//    'cover' => 'https://images.unsplash.com/photo-1618331835717-801e976710b2?auto=format&fit=crop&w=400',
//    'icon' => '🧸',
//    'category' => 'video',
//    'group_name' => '1、文生视频',
//    'workflow_id' => '7621091765098217507',
//    'input_component' => 'VideoTextToVideoInput',
//    'output_component' => 'VideoOutput',
//    // 计费配置（你可以根据实际情况调整）
//    'token_ratio' => 15,
//    'base_fee' => 300,
//    'handler_class' => \App\Services\Workflow\Handlers\VideoCreateHandler::class,  // 🚨 注册处理器
//    // 🚨 输入映射配置：用户输入 -> Coze 参数（简化版，只映射核心参数）
//    'input_mapping' => [
//        'fields' => [
//            'prompt' => 'content',  // 用户输入的 prompt -> Coze 的 script（核心参数）
//        ],
//        'default_values' => [],   // 无默认值
//    ],
//],

//    't2v_test0004' => [
//    'name' => '动漫风格',
//    'desc' => '动漫风格演绎家庭亲子情感故事',
//    // 🚨 加上 cover 字段，填入你的图片地址
//    'cover' => 'https://images.unsplash.com/photo-1618331835717-801e976710b2?auto=format&fit=crop&w=400',
//    'icon' => '🧸',
//    'category' => 'video',
//    'group_name' => '1、文生视频',
//    'workflow_id' => '7621096348507389979',
//    'input_component' => 'VideoTextToVideoInput',
//    'output_component' => 'VideoOutput',
//    // 计费配置（你可以根据实际情况调整）
//    'token_ratio' => 15,
//    'base_fee' => 100,
//    'handler_class' => \App\Services\Workflow\Handlers\VideoCreateHandler::class,  // 🚨 注册处理器
//    // 🚨 输入映射配置：用户输入 -> Coze 参数（简化版，只映射核心参数）
//    'input_mapping' => [
//        'fields' => [
//            'prompt' => 'content',  // 用户输入的 prompt -> Coze 的 script（核心参数）
//        ],
//        'default_values' => [],   // 无默认值
//    ],
//],

    // ==================== 图片生成组 ====================
    'PsychologicalImg' => [
    'name' => '心理学理论演绎',
    'desc' => '将复杂的心理学概念具象化为学生易懂的漫画或解剖示意图',
    // 🚨 加上 cover 字段
    'cover' => 'https://images.unsplash.com/photo-1559757175-5700dde675bc?auto=format&fit=crop&w=400',
    'icon' => '🧠',
    'category' => 'image',
    'group_name' => '1、文生图片',
    'workflow_id' => '7616253702165266475',  // 🚨 请替换为真实的图片生成工作流 ID
    'provider' => 'yunwu_image',
    'image_model' => env('YUNWU_IMAGE_MODEL', 'gpt-image-2'),
    'input_component' => 'ImageInput',  // 🚨 改用通用组件
    'output_component' => 'ImageOutput',
    // 计费配置（你可以根
        //据实际情况调整）
    'token_ratio' => 15,
    'base_fee' => 300,
    'handler_class' => \App\Services\Workflow\Handlers\ImageCreateHandler::class,  // 🚨 注册处理器
    // 🚨 输入映射配置（简化版：只映射核心参数）
    'input_mapping' => [
        'fields' => [
            'prompt' => 'prompt',  // 用户输入的 prompt -> Coze 的 text（核心参数）
        ],
        'default_values' => [],   // 无默认值
    ],
],

//    'xuexiliriqian' => [
//        'name' => '学习力日签',
//        'desc' => '输入主题，一键生成学习力日签',
//        // 🚨 加上 cover 字段
//        'cover' => 'https://images.unsplash.com/photo-1635070041078-e363dbe005cb?auto=format&fit=crop&w=400',
//        'icon' => '⚗️',
//        'category' => 'image',
//        'group_name' => '1、文生图片',
//        'workflow_id' => '7621122888843067398',
//        'input_component' => 'ImageInput',  // 🚨 改用通用组件
//        'output_component' => 'ImageOutput',
//        // 计费配置（你可以根据实际情况调整）
//        'token_ratio' => 20,
//        'base_fee' => 300,
//        'handler_class' => \App\Services\Workflow\Handlers\ImageCreateHandler::class,  // 🚨 注册处理器
//        // 🚨 输入映射配置（简化版：只映射核心参数）
//        'input_mapping' => [
//            'fields' => [
//                'prompt' => 'theme',  // 用户输入的 prompt -> Coze 的 prompt（核心参数）
//            ],
//            'default_values' => [],   // 无默认值
//        ],
//    ],

    // --- 文案与排版类工作流 ---

    'half_public_wechat' => [
    'name' => '公众号推文生成',
    'desc' => '支持今日热点候选、素材二创、风格记忆和公众号排版模板',
        'cover' => '/assets/gongzhonghao.png',
    'icon' => '📚',
    'category' => 'article',
    'group_name' => '1. AI 获客流量联盟',
    'provider' => 'yunwu_wechat_article',
    'model' => env('YUNWU_WECHAT_ARTICLE_MODEL', env('YUNWU_DEFAULT_MODEL', 'gpt-5.5')),
    'workflow_id' => 'yunwu_wechat_article',
    'input_component' => 'CopywritingInput',
    'output_component' => 'CopywritingOutput',
    'handler_class' => \App\Services\Workflow\Handlers\CopywritingHandler::class,
    'token_ratio' => 30,
    'is_fixed_fee' => false,
    'is_vip' => false,
    'require_personal_info' => true,
    'input_mapping' => [
        'fields' => [
            'prompt'             => 'prompt',
            'source_mode'        => 'source_mode',
            'source_material'    => 'source_material',
            'topic_direction'    => 'topic_direction',
            'url'                => 'url',
            'article_type'       => 'article_type',
            'target_reader'      => 'target_reader',
            'style_requirements' => 'style_requirements',
            'style_name'         => 'style_name',
            'layout_theme'       => 'layout_theme',
            'remember_style'     => 'remember_style',
        ],
        'default_values' => [
            'source_mode' => 'material',
            'article_type' => 'hot_english_commentary',
            'target_reader' => '25-45 岁关注孩子英语学习的妈妈',
            'layout_theme' => 'clean_wechat',
        ],
    ],
],

    // 将 copywriting0002 和 0003 放在外部平级（解决之前的嵌套 Bug）
    // 'copywriting0002' => [
    //     'name' => '对标文案抓取',
    //     'desc' => '输入dy对标账号的名字，一件抓取文案',
    //     'icon' => '🧠',
    //     'category' => 'copywriting',  // 🚨 保持 copywriting，对应 /user/ai/copywriting 路由
    //     // 'group_name' => '2、短视频脚本',
    //     'workflow_id' => '填入对应ID',
    //     'input_component' => 'CopywritingInput',
    //     'output_component' => 'CopywritingOutput',
    //     'handler_class' => \App\Services\Workflow\Handlers\CopywritingHandler::class,
    //     'base_fee' => 6,
    //     'input_mapping' => [
    //         'fields' => ['prompt' => 'article', 'url' => 'url', 'theme_color' => 'theme_color'],
    //         'default_values' => ['url' => '', 'theme_color' => '#2D5CFE'],
    //     ],
    // ],

    // --- AI+ 获客流量联盟：底层资产清洗引擎 ---

    'clean_personal_info' => [
    'name' => '知识库清洗与母题裂变',
    'desc' => '清洗用户输入的 12 个维度颗粒化信息，提炼标准全景并裂变 3 个核心母题',
        'cover' => '/assets/knowledgebase.png',
    'icon' => '🧠',
    'category' => 'system', // 设为 system，避免它出现在普通工具列表里
    'group_name' => '系统底层引擎',
    'provider' => 'yunwu_chat',
    'model' => env('YUNWU_PRODUCT_ASSET_MODEL', env('YUNWU_DEFAULT_MODEL', 'gpt-5.5')),
    'workflow_id' => '7621511906352005139', // 🚨 替换为您专门做清洗的 Coze 工作流 ID
    'input_component' => 'Hidden', // 隐藏组件，前端走定制页面
    'output_component' => 'Hidden',
    'handler_class' => \App\Services\Workflow\Handlers\CopywritingHandler::class, // 复用基础的文本处理 Handler 即可
    'base_fee' => 0,  //录入资料通常不扣费，或根据您的运营策略调整
    // 计费配置（你可以根据实际情况调整）
    'token_ratio' => 15,
    'is_fixed_fee' => true,
    'is_vip' => false,
    // 🚨 完美匹配前端与 Coze 节点的输入
    'input_mapping' => [
        'fields' => [
            // 前端发来的是 'prompt' (里面装着 JSON.stringify 后的 12 维度数据)
            // 这里将它映射给 Coze 的开始节点参数，假设您在 Coze 里定义的参数名叫 'user_raw_info'
            'prompt' => 'user_raw_info',
        ],
        'default_values' => [
            // 无需特殊默认值
        ],
    ],
],

    // AI 获客 - 半公域系列
    'half_public_xiaohongshu' => [
    'name' => '小绿书爆款生成',
    'desc' => '基于个人知识库，一键生成带有情绪价值的小红书风格文案',
    'group_name' => '1. AI 获客流量联盟', // 确保排序在最前面'cover'

        'cover' => '/assets/xiaolvshu.png',
    'icon' => '📖',
    // 计费配置（你可以根据实际情况调整）
    'token_ratio' => 15,
    'base_fee' => 300,                 // 消耗积分
    // 前端对应的组件名（必须在 Index.vue 中 import 了）
    'input_component' => 'AiPlusInput',   // 使用新开发的通用输入
    'output_component' => 'AiPlusOutput', // 使用新开发的通用输出
    'require_personal_info' => true,      // 强制知识库拦截
    'handler_class' => \App\Services\Workflow\Handlers\CopywritingCreateHandler::class,
    'workflow_id' => '7627176512786432046',
    'category' => 'AI+流量获客',
    'input_mapping' => [
        'fields' => [
            'prompt'          => 'prompt',
            'conversion_goal' => 'conversion_goal', // 👈 匹配你前端真实的传参名
            'need_image'      => 'is_need_image',   // 👈 生图开关的正确映射
            'panorama'        => 'panorama',
            'motif'           => 'motif',           // 🚀 核心修复：严格映射单数 motif
        ],
        'default_values' => [
            'conversion_goal' => '种草转化',
            'is_need_image'   => false,
            'panorama'        => '',
            'motif'           => '',
        ],
    ],
],

    'private_domain_moments' => [
    'name' => '朋友圈文案生成', // 🚨 我们的前端 AiPlusInput 只要识别到“朋友圈”三个字，就会自动把目标切换为“树立人设”等
    'desc' => '基于个人知识库，一键生成极具吸引力、带呼吸感的微信朋友圈文案',
    'group_name' => '1. AI 获客流量联盟',
        'cover' => '/assets/moment.png',
    'icon' => '📱',
    // 计费配置（你可以根据实际情况调整）
    'token_ratio' => 20,
    'base_fee' => 350,
    'input_component' => 'MomentsInput',
    'output_component' => 'MomentsOutput',
    'require_personal_info' => true,      // 强制知识库拦截！
    'handler_class' => \App\Services\Workflow\Handlers\CopywritingCreateHandler::class,
    'provider' => 'yunwu_moments',
    'model' => env('YUNWU_CHAT_MODEL', env('YUNWU_DEFAULT_MODEL', 'gpt-5.5')),
    'image_model' => env('YUNWU_IMAGE_MODEL', 'gpt-image-2'),
    'workflow_id' => '7627170501554618406', // 👈 记得换成你真实的工作流 ID！
    'category' => 'AI+流量获客',
    'input_mapping' => [
        'fields' => [
            'prompt'          => 'prompt',
            'conversion_goal' => 'conversion_goal', // 👈 匹配你前端真实的传参名
            'need_image'      => 'is_need_image',   // 👈 生图开关的正确映射
            'panorama'        => 'panorama',
            'motif'           => 'motif',           // 🚀 核心修复：严格映射单数 motif
        ],
        'default_values' => [
            'conversion_goal' => '种草转化',
            'is_need_image'   => false,
            'panorama'        => '',
            'motif'           => '',
        ],
    ],
],

    'xiaohongshu_bomb' => [
    'name' => '小红书爆款生成',
    'desc' => '基于个人知识库，精准捕捉热点，生成极具点击欲望的小红书爆款图文文案',
    'group_name' => '1. AI 获客流量联盟',
        'cover' => '/assets/xiaohongshu.png',
    'icon' => '📕',
    'token_ratio' => 15,
    'base_fee' => 0,
    'input_component' => 'XiaohongshuInput',
    'output_component' => 'XiaohongshuOutput',
    'require_personal_info' => true,
    'handler_class' => \App\Services\Workflow\Handlers\CopywritingCreateHandler::class,
    'provider' => 'yunwu_xiaohongshu',
    'model' => env('YUNWU_CHAT_MODEL', env('YUNWU_DEFAULT_MODEL', 'gpt-5.5')),
    'image_model' => env('YUNWU_IMAGE_MODEL', 'gpt-image-2'),
    'workflow_id' => 'yunwu_xiaohongshu_bomb',
    'category' => 'AI+流量获客',
    'input_mapping' => [
        'fields' => [
            'prompt'          => 'prompt',
            'target'          => 'conversion_goal',
            'conversion_goal' => 'conversion_goal', // 👈 匹配你前端真实的传参名
            'need_image'      => 'is_need_image',   // 👈 生图开关的正确映射
            'panorama'        => 'panorama',
            'motif'           => 'motif',           // 🚀 核心修复：严格映射单数 motif
        ],
        'default_values' => [
            'conversion_goal' => '种草转化',
            'is_need_image'   => false,
            'panorama'        => '',
            'motif'           => '',
        ],
    ],


],

    'public_domain_xianyu_rewrite' => [
        'name' => '闲鱼详情改写',
        'desc' => '粘贴采集来的闲鱼详情描述，挂载产品资产与27支点，轻改成更适合咨询转化的文案',
        'group_name' => '2. AI 公域流量引擎',
        'icon' => '闲',
        'token_ratio' => 15,
        'base_fee' => 300,
        'input_component' => 'XianyuInput',
        'output_component' => 'XianyuOutput',
        'require_personal_info' => true,
        'handler_class' => \App\Services\Workflow\Handlers\CopywritingCreateHandler::class,
        'provider' => 'yunwu_xianyu',
        'model' => env('YUNWU_CHAT_MODEL', env('YUNWU_DEFAULT_MODEL', 'gpt-5.5')),
        'workflow_id' => 'yunwu_xianyu_rewrite',
        'category' => 'AI+流量获客',
        'input_mapping' => [
            'fields' => [
                'prompt' => 'prompt',
                'conversion_goal' => 'conversion_goal',
                'panorama' => 'panorama',
                'motif' => 'motif',
            ],
            'default_values' => [
                'conversion_goal' => '提升咨询转化',
                'panorama' => '',
                'motif' => '',
            ],
        ],
    ],

    // 视频号IP爆款文案生成
    'half_public_video_channel_script' => [
    'name' => '视频号IP口播文案',
        'cover' => '/assets/shipinghao.png',
    'icon' => '💻️',
    'group_name' => '1. AI 获客流量联盟',
    'category' => 'AI+流量获客',
    'workflow_id' => '7626675227942174735', // 已更新为你提供的真实 ID

    // 我们即将编写的 Vue 组件
    'input_component' => 'VideoChannelInput',
    'output_component' => 'VideoChannelOutput',

    'handler_class' => \App\Services\Workflow\Handlers\VideoChannelScriptHandler::class,

    // 自动注入用户的 IP 全景信息和核心母题
    'require_personal_info' => true,

    'input_mapping' => [
        'fields' => [
            'prompt'   => 'xuanti',    // 修复前端到 Coze 的选题映射
            'panorama' => 'panorama',  // 知识库全景信息

            // 🚀 核心修复：同时保留单数和复数，完美骗过控制器！
            'motif'    => 'motifs',    // 第一层：让知识库顺利把数据注入到 inputData['motifs'] 中
            'motifs'   => 'motifs',    // 第二层：让归一化处理顺利将 inputData['motifs'] 打包发给 Coze
        ],
        'default_values' => [
            // 如果有需要默认写死的参数，可以放这里
        ]
    ],
    'token_ratio' => 15,
    // 计费配置（你可以根据实际情况调整）
    'base_fee' => 50,
],

    // 抖音IP爆款文案生成
    'public_domain_douyin_script' => [
        'name' => '抖音爆款口播文案',
        'icon' => '🎵',
        'group_name' => '2. AI 公域流量引擎', // 你可以根据实际情况修改分组名
        'category' => 'AI+公域',
        // 💡 请替换为你专门为抖音调教的 Coze 工作流 ID
        'workflow_id' => '7627023512561352739',

        'input_component' => 'DouyinInput',
        'output_component' => 'DouyinOutput',

        'handler_class' => \App\Services\Workflow\Handlers\VideoChannelScriptHandler::class,
        'require_personal_info' => true,

        // 完美复用我们刚才发明的“双重映射”黑科技
        'input_mapping' => [
            'fields' => [
                'prompt'   => 'xuanti',
                'panorama' => 'panorama',
                'motif'    => 'motifs',
                'motifs'   => 'motifs',
            ],
            'default_values' => []
        ],
        'token_ratio' => 15,
        'base_fee' => 100,
    ],

    // AI 效率工具
    'copywriting_extract' => [
        'name' => '文案爬取及对标创作',
        'desc' => '一键提取抖音视频文案，为对标账号创作提供精准参考',
        'group_name' => '效率工具合集', // 可根据你的侧边栏调整
        'cover' =>'/assets/wenanpaqu.png',
        'icon' => '✂️',
        'token_ratio' => 0,
        'base_fee' => 800, // 提取文案比较便宜，费用可以调低
        'input_component' => 'CopywritingExtractInput',   // 🚀 指向全新的 Input
        'output_component' => 'CopywritingExtractOutput', // 🚀 指向全新的 Output
        'require_personal_info' => false, // 这个纯工具不需要挂载知识库
        'handler_class' => \App\Services\Workflow\Handlers\CopywritingExtractHandler::class,
        'workflow_id' => '7627416090884341800', // 你提供的最新工作流 ID
        'category' => 'AI+流量获客',
        'input_mapping' => [
            'fields' => [
                'link' => 'link', // 👈 极简映射，只要一个 link
            ],
            'default_values' => [
                'link' => '',
            ],
        ],
    ],

    'GenRolePicture' => [
        'name' => '形象照一键生成',
        'desc' => '上传自己的照片，然后一键生成形象照',
        // 🚨 加上 cover 字段
        'cover' => '/assets/xingxiangzhao.png',
        'icon' => '👤',
        'category' => 'image',
        'group_name' => '1、生成形象照',
        'workflow_id' => '7627449849520898100',  // 🚨 请替换为真实的图片生成工作流 ID
        'input_component' => 'GenRolePictureInput',  // 🚨 改用通用组件
        'output_component' => 'GenRolePictureOutput',

        // 计费配置（你可以根据实际情况调整）
        'token_ratio' => 20,
        'base_fee' => 1200,
        'handler_class' => \App\Services\Workflow\Handlers\ImageCreateHandler::class,  // 🚨 注册处理器
        // 🚨 输入映射配置（简化版：只映射核心参数）
        'input_mapping' => [
            'fields' => [
                'user_picture' => 'img',  // 用户输入的 prompt -> Coze 的 text（核心参数）
            ],
            'default_values' => [],   // 无默认值
        ],

    ],

];
