<?php

return [
    'dailyhot_driver' => env('DAILYHOT_DRIVER', 'grasshot'),
    'dailyhot_base_url' => env('DAILYHOT_BASE_URL', 'https://api.chinasclm.com/api/api-hot'),
    'dailyhot_proxy' => env('DAILYHOT_PROXY', ''),
    'stale_minutes' => (int) env('CONTENT_TRENDS_STALE_MINUTES', 30),
    'card_item_limit' => (int) env('CONTENT_TRENDS_CARD_ITEM_LIMIT', 10),

    'groups' => [
        'recommended' => '推荐',
        'general' => '综合',
    ],

    'sources' => [
        'douyin' => ['platform' => 'douyin', 'title' => '抖音', 'list_label' => '热点榜', 'group' => 'recommended', 'provider' => 'dailyhot', 'route' => 'douyin'],
        'xiaohongshu' => ['platform' => 'xiaohongshu', 'title' => '小红书', 'list_label' => '实时热榜', 'group' => 'recommended', 'provider' => 'tikhub', 'list_type' => 'hot'],
        'bilibili' => ['platform' => 'bilibili', 'title' => '哔哩哔哩', 'list_label' => '热门榜', 'group' => 'recommended', 'provider' => 'dailyhot', 'route' => 'bilihot'],
        'zhihu' => ['platform' => 'zhihu', 'title' => '知乎', 'list_label' => '热榜', 'group' => 'recommended', 'provider' => 'dailyhot', 'route' => 'zhihu'],
        'weibo' => ['platform' => 'weibo', 'title' => '微博', 'list_label' => '热搜榜', 'group' => 'general', 'provider' => 'dailyhot', 'route' => 'weibo'],
        'baidu' => ['platform' => 'baidu', 'title' => '百度', 'list_label' => '实时热点', 'group' => 'general', 'provider' => 'dailyhot', 'route' => 'baidu'],
        'tieba' => ['platform' => 'tieba', 'title' => '百度贴吧', 'list_label' => '热议榜', 'group' => 'general', 'provider' => 'dailyhot', 'route' => 'tieba'],
        'sspai' => ['platform' => 'sspai', 'title' => '少数派', 'list_label' => '热榜', 'group' => 'general', 'provider' => 'dailyhot', 'route' => 'sspai'],
    ],

    'keyword_groups' => [
        '社会热点' => ['社会', '新闻', '政策', '民生', '公共', '事件', '法律'],
        '教育培训' => ['教育', '学校', '学生', '孩子', '家长', '英语', '学习', '考试', '老师'],
        '财经金融' => ['财经', '股票', '基金', '金融', '银行', '投资', '经济', '房价'],
        '科技互联网' => ['AI', '人工智能', '科技', '互联网', '手机', '数码', '软件', '机器人'],
        '影视娱乐' => ['电影', '电视剧', '综艺', '明星', '音乐', '演出', '短剧'],
        '健康生活' => ['健康', '医疗', '养生', '运动', '减肥', '睡眠'],
        '消费商业' => ['消费', '品牌', '电商', '零售', '汽车', '旅游', '酒店'],
        '情感家庭' => ['情感', '爱情', '婚姻', '家庭', '亲子', '心理'],
    ],
];
