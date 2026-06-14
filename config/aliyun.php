<?php

return [
    'sms' => [
        'debug' => env('SMSSEND_DEBUG', false),
        'accesskey_id' => env('ALIYUN_SENDSMS_ACCESSKEY_ID'),
        'accesskey_secret' => env('ALIYUN_SENDSMS_ACCESSKEY_SECRET'),
        'sign_name' => env('ALIYUN_SENDSMS_SIGNNAME'),
        'template_code' => [
            'checkcode' => env('ALIYUN_SENDSMS_TEMPLATECODE_CHECKCODE'),
            'reg' => env('ALIYUN_SENDSMS_TEMPLATECODE_REG', env('ALIYUN_SENDSMS_TEMPLATECODE_CHECKCODE')),
            'login' => env('ALIYUN_SENDSMS_TEMPLATECODE_LOGIN', env('ALIYUN_SENDSMS_TEMPLATECODE_CHECKCODE')),
            'modify' => env('ALIYUN_SENDSMS_TEMPLATECODE_MODIFY'),
            'reset' => env('ALIYUN_SENDSMS_TEMPLATECODE_RESET'),
            'notify' => env('ALIYUN_SENDSMS_TEMPLATECODE_NOTIFY'),
            'mp_bind' => env('ALIYUN_SENDSMS_TEMPLATECODE_MP_BIND'),
        ],
    ],
    'captcha' => [
        'enabled' => env('ALIYUN_CAPTCHA_ENABLED', false),
        'accesskey_id' => env('ALIYUN_CAPTCHA_ACCESSKEY_ID'),
        'accesskey_secret' => env('ALIYUN_CAPTCHA_ACCESSKEY_SECRET'),
        'sceneid' => [
            'login' => env('ALIYUN_CAPTCHA_LOGIN_SCENEID'),
            'testcard_login' => env('ALIYUN_CAPTCHA_TESTCARD_LOGIN_SCENEID'),
        ],
    ],
];
