<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'tikhub' => [
        'base_url' => env('TIKHUB_BASE_URL', 'https://api.tikhub.io'),
        'api_key' => env('TIKHUB_API_KEY'),
    ],

    'moore_wechat' => [
        'skill_dir' => env('MOORE_WECHAT_SKILL_DIR'),
        'python' => env('MOORE_WECHAT_PYTHON'),
    ],

    'heygen' => [
        'base_url' => env('HEYGEN_BASE_URL', 'https://api.heygen.com'),
        'api_key' => env('HEYGEN_API_KEY'),
    ],

    'h3_comfy' => [
        'base_url' => env('H3_COMFY_BASE_URL', ''),
        'token' => env('H3_COMFY_TOKEN', ''),
        'input_path' => env('H3_COMFY_INPUT_PATH', ''),
        'connect_timeout' => env('H3_COMFY_CONNECT_TIMEOUT', 15),
        'timeout' => env('H3_COMFY_TIMEOUT', 300),
    ],

    'h3_pipeline' => [
        'base_url' => env('H3_PIPELINE_BASE_URL', ''),
        'token' => env('H3_PIPELINE_TOKEN', ''),
        'connect_timeout' => env('H3_PIPELINE_CONNECT_TIMEOUT', 15),
        'timeout' => env('H3_PIPELINE_TIMEOUT', 300),
    ],

];
