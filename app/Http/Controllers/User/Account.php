<?php

namespace App\Http\Controllers\User;

use AlibabaCloud\Credentials\Credential;
use AlibabaCloud\SDK\Captcha\V20230305\Captcha;
use AlibabaCloud\SDK\Captcha\V20230305\Models\VerifyIntelligentCaptchaRequest;
use AlibabaCloud\SDK\Dysmsapi\V20170525\Dysmsapi;
use AlibabaCloud\SDK\Dysmsapi\V20170525\Models\SendSmsRequest;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserGroup;
use App\Models\UserTransaction;
use App\Services\CacheKey;
use App\Services\UserActions;
use Carbon\Carbon;
use Darabonba\OpenApi\Models\Config;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Psr\SimpleCache\InvalidArgumentException;

class Account extends Controller
{
    /**
     * h5登录，获取验证码
     *
     * @return JsonResponse
     *
     * @throws InvalidArgumentException
     */
    public function getCode(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|regex:/^1[3-9]\d{9}$/',
            'captcha_verify' => 'required',
            'key' => 'required',
        ], [
            'phone.required' => '请输入手机号',
            'phone.regex' => '手机号格式不正确',
            'captcha_verify.required' => '验证码错误',
            'key.required' => '登录失败',
        ]);

        $phone = $validated['phone'];
        $captcha_verify = $validated['captcha_verify'];
        $key = $validated['key'];

        // 解码aesKey
        $priKey = openssl_get_privatekey(config('app.transport_crypto_private_key'));
        openssl_private_decrypt(base64_decode($key), $aesKey, $priKey, OPENSSL_PKCS1_OAEP_PADDING);

        try {
            // 阿里云验证码检验
            $client = new Captcha(new Config([
                'accessKeyId' => \config('aliyun.captcha.accesskey_id'),
                'accessKeySecret' => \config('aliyun.captcha.accesskey_secret'),
                'endpoint' => 'captcha.cn-shanghai.aliyuncs.com',
                'connectTimeout' => 5000,
                'readTimeout' => 5000,
            ]));
            $req = new VerifyIntelligentCaptchaRequest([
                'sceneId' => \config('aliyun.captcha.sceneid.login'),
                'captchaVerifyParam' => $captcha_verify,
            ]);
            $resp = $client->verifyIntelligentCaptcha($req);
            if (! $resp->body->result->verifyResult) {
                return $this->Error('验证码发送失败');
            }

            // 发送验证码，检查是否已过60s
            $lock = Cache::get(CacheKey::UserLoginSendCodeLock.$phone);
            if ($lock) {
                return $this->Error('验证码发送失败，请'.(time() - $lock).'秒后重试');
            }

            $smsCode = rand(1000, 9999);
            if (\config('aliyun.sms.debug')) { // 调试模式，将验证码写入日志
                Log::debug('登录验证码: '.$smsCode);
            } else {
                $sms_client = new Dysmsapi(
                    new Config([
                        'credential' => new Credential,
                        'accessKeyId' => \config('aliyun.sms.accesskey_id'),
                        'accessKeySecret' => \config('aliyun.sms.accesskey_secret'),
                        'endpoint' => 'dysmsapi.aliyuncs.com',
                        'connectTimeout' => 5000,
                        'readTimeout' => 5000,
                    ])
                );
                $sendSmsRequest = new SendSmsRequest([
                    'signName' => \config('aliyun.sms.sign_name'),
                    'templateCode' => \config('aliyun.sms.template_code.checkcode'),
                    'phoneNumbers' => $phone,
                    'templateParam' => json_encode([
                        'code' => $smsCode,
                    ]),
                ]);
                $sms_client->sendSms($sendSmsRequest);
            }

            // 写入锁
            Cache::set(CacheKey::UserLoginSendCodeLock.$phone, time() + 60, 60);
            // 写入验证码
            Cache::set(CacheKey::UserLoginSendCode.$phone, [$smsCode, $aesKey], 600); // 验证码10分钟内有效

            return $this->Success('');
        } catch (\Exception $e) {
            Log::channel('error')->error($e->getMessage()."\r\n".$e->getTraceAsString());

            return $this->Error($e->getMessage());
        }
    }

    /**
     * 用户登录接口
     */
    public function login(Request $request): JsonResponse
    {
        try {
            // 验证请求参数
            $validated = $request->validate([
                'phone' => 'required|regex:/^1[3-9]\d{9}$/',
                'code' => 'required|array',
                'share' => 'numeric',
            ], [
                'phone.required' => '请输入手机号',
                'phone.regex' => '手机号格式不正确',
                'code.required' => '请输入验证码',
                'code.array' => '请输入验证码',
            ]);
            $phone = $validated['phone'];
            $code = $validated['code'];
            $share = $validated['share'];
            // 加载缓存内保存的验证码和加密key
            $d = Cache::get(CacheKey::UserLoginSendCode.$phone);
            if (! $d) {
                return $this->Error('验证码错误');
            }
            // 解密客户端提交的code
            $decode = openssl_decrypt(
                data: base64_decode($code['data']),
                cipher_algo: 'aes-256-cbc',
                passphrase: base64_decode($d[1]),
                options: OPENSSL_RAW_DATA,
                iv: base64_decode($code['iv'])
            );
            // 比对
            if ($decode === false || $decode != $d[0]) {
                return $this->Error('验证码错误');
            }
            // 检查账号信息
            $user = User::query()->where('phone', $phone)->first();
            if (! $user) {
                // 新注册
                $user = User::RegisterNewUser($phone, substr($phone, 0, 3).'****'.substr($phone, -4));
                if ($share) { // 有邀请人
                    DB::transaction(function () use ($share, $user) {
                        $share_user = User::find($share);
                        if ($share_user) {
                            $action = new UserActions;
                            $action->walletChange(
                                point_type: 'workflow_points',
                                user_id: $share_user->id,
                                type: true,
                                price: \config('center.workflow.exchange_rate') * 5,
                                detail: '邀请新用户获赠积分',
                                order_id: null,
                                transaction_type: UserTransaction::TransactionType_SystemGift,
                                transaction_data: [
                                    'new_user_id' => $user->id,
                                ],
                                transaction_at: Carbon::now()
                            );
                        }
                    });
                }
            }
            // 登录用户
            Auth::guard('web')->login($user, true);
            $request->session()->regenerate();

            return $this->Success([
                'user_id' => $user->id,
                'phone' => $user->phone,
                'nick_name' => $user->nick_name,
                'group_id' => $user->group_id,
            ], '登录成功');
        } catch (\Exception $exception) {
            return $this->Error($exception->getMessage());
        }
    }

    /**
     * 用户登出接口
     */
    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();

        return $this->Success(null, '登出成功');
    }

    /**
     * 获取当前登录用户信息
     */
    public function info(Request $request): JsonResponse
    {
        $user = $request->user('web');

        if (! $user) {
            return $this->NeedLogin();
        }

        $group = null;
        if ($user->group_id) {
            $group = UserGroup::find($user->group_id);
        }

        $r = [
            'user_id' => $user->id,
            'phone' => $user->phone,
            'nick_name' => $user->nick_name,
            'created_at' => $user->created_at->format(DATE_W3C),
            'group_id' => $user->group_id,
            'group_name' => $user->group_id ? ($group?->name ?? '注册会员') : '注册会员',
        ];
        $wallet = $user->wallet;
        $r['wallet'] = [
            'balance' => $wallet->balance ?? 0,
            'workflow_points' => $wallet->workflow_points ?? 0,
        ];

        return $this->Success($r);
    }
}
