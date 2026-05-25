<?php
namespace App\Services;
class CacheKey
{
    const UserLoginSendCodeLock = 'ulscl_'; // 手机登录发送验证码
    const UserLoginSendCode = 'ulsc_'; // 记录手机登录发送的验证码

    const UserIndexDataCache = 'uidc_'; // 用户中心首页统计信息缓存
}
