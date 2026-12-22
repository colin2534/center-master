<?php
return [
    'queue_connection' => env('PRODUCTION_MEDIA_QUEUE_CONNECTION'),
    'queue_name' => env('PRODUCTION_MEDIA_QUEUE_NAME', 'default'),
    'lock_store' => env('PRODUCTION_MEDIA_LOCK_STORE', 'redis'),
];
