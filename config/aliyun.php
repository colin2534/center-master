<?php

/**
 * 阿里云短信发送配置
 */
return [
    'sms' => [ // 短信配置
        'debug' => env('SMSSEND_DEBUG', false), // 调试模式下，发送内容会写入日志
        'accesskey_id' => env('ALIYUN_SENDSMS_ACCESSKEY_ID'),
        'accesskey_secret' => env('ALIYUN_SENDSMS_ACCESSKEY_SECRET'),
        'sign_name' => env('ALIYUN_SENDSMS_SIGNNAME'), // 短信签名
        'template_code' => [ // 短信模板代码
            'checkcode' => env('ALIYUN_SENDSMS_TEMPLATECODE_CHECKCODE'), // 登录验证码模板
        ],
    ],
    'captcha' => [ // 验证码配置
        'accesskey_id' => env('ALIYUN_CAPTCHA_ACCESSKEY_ID'),
        'accesskey_secret' => env('ALIYUN_CAPTCHA_ACCESSKEY_SECRET'),
        'sceneid' => [ // 场景id
            'login' => env('ALIYUN_CAPTCHA_LOGIN_SCENEID'), // 登录页
            'testcard_login' => env('ALIYUN_CAPTCHA_TESTCARD_LOGIN_SCENEID'), // 测评卡登录页
        ],
    ],
];
