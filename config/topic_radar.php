<?php

return [
    'queue' => [
        'connection' => env('TOPIC_RADAR_QUEUE_CONNECTION'),
        'name' => env('TOPIC_RADAR_QUEUE', 'topic-radar'),
    ],
    'analysis' => [
        'max_groups_per_run' => (int) env('TOPIC_RADAR_MAX_AI_GROUPS', 3),
    ],
    'discovery' => [
        'request_timeout' => env('TOPIC_RADAR_DISCOVERY_TIMEOUT', 35),
        'request_retries' => env('TOPIC_RADAR_DISCOVERY_RETRIES', 1),
        'retry_sleep_ms' => env('TOPIC_RADAR_DISCOVERY_RETRY_SLEEP_MS', 400),
        'xiaohongshu' => [
            'sort_type' => env('TOPIC_RADAR_XIAOHONGSHU_SORT_TYPE', 'general'),
            'note_type' => env('TOPIC_RADAR_XIAOHONGSHU_NOTE_TYPE', '不限'),
            'time_filter' => env('TOPIC_RADAR_XIAOHONGSHU_TIME_FILTER', '不限'),
        ],
        'douyin' => [
            'sort_type' => env('TOPIC_RADAR_DOUYIN_SORT_TYPE', 0),
        ],
        'wechat' => [
            'sort' => env('TOPIC_RADAR_WECHAT_SORT', 0),
        ],
    ],
];
