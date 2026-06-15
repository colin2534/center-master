<?php

return [
    'enabled' => (bool) env('SHOUQIANBA_ENABLED', false),
    'base_url' => env('SHOUQIANBA_BASE_URL', 'https://vsi-api.shouqianba.com'),
    'vendor_sn' => env('SHOUQIANBA_VENDOR_SN', ''),
    'vendor_key' => env('SHOUQIANBA_VENDOR_KEY', ''),
    'app_id' => env('SHOUQIANBA_APP_ID', ''),
    'activate_code' => env('SHOUQIANBA_ACTIVATE_CODE', ''),
    'device_id' => env('SHOUQIANBA_DEVICE_ID', 'GEMSBABY_AI_RECHARGE_001'),
    'terminal_sn' => env('SHOUQIANBA_TERMINAL_SN', ''),
    'terminal_key' => env('SHOUQIANBA_TERMINAL_KEY', ''),
    'checkin_date' => env('SHOUQIANBA_CHECKIN_DATE', ''),
    'notify_url' => env('SHOUQIANBA_NOTIFY_URL', env('APP_URL').'/payment/shouqianba/notify'),
    'return_url' => env('SHOUQIANBA_RETURN_URL', env('APP_URL').'/payment/shouqianba/return'),
    'order_expire_minutes' => (int) env('SHOUQIANBA_ORDER_EXPIRE_MINUTES', 4),
    'public_key' => env('SHOUQIANBA_PUBLIC_KEY', ''),
    'payway' => env('SHOUQIANBA_PAYWAY', '3'),
    'sub_payway' => env('SHOUQIANBA_SUB_PAYWAY', '2'),
    'operator' => env('SHOUQIANBA_OPERATOR', 'GEMSBABY'),
    'timeout' => (int) env('SHOUQIANBA_TIMEOUT', 20),
    'supported_payways' => [
        '2' => '支付宝',
        '3' => '微信',
        '17' => '云闪付',
    ],
];
