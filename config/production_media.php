<?php
return [
    'allowed_user_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('PRODUCTION_MEDIA_ALLOWED_USER_IDS', ''))))),
    'queue_connection' => env('PRODUCTION_MEDIA_QUEUE_CONNECTION'),
    'queue_name' => env('PRODUCTION_MEDIA_QUEUE_NAME', 'default'),
    'lock_store' => env('PRODUCTION_MEDIA_LOCK_STORE', 'redis'),
];
