<?php

namespace App\Http\Controllers\User;

use AlibabaCloud\SDK\Captcha\V20230305\Captcha;
use AlibabaCloud\SDK\Captcha\V20230305\Models\VerifyIntelligentCaptchaRequest;
use AlibabaCloud\SDK\Dysmsapi\V20170525\Dysmsapi;
use AlibabaCloud\SDK\Dysmsapi\V20170525\Models\SendSmsRequest;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserGroup;
use App\Services\CacheKey;
use App\Services\ApiKeyProvisioner;
use App\Services\ReferralService;
use Darabonba\OpenApi\Models\Config;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;

class Account extends Controller
{
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate(['current_password' => ['nullable', 'string', 'max:255'], 'password' => ['required', 'string', 'max:255', 'confirmed']]);
        $user = $request->user('web');
        if ($user->password && ! Hash::check($data['current_password'] ?? '', $user->password)) return $this->Error('当前密码不正确');
        $user->password = $data['password'];
        $user->save();
        $request->session()->regenerate();
        return $this->Success(null, '密码已更新');
    }
    public function emailLogin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $user = User::where('email', mb_strtolower(trim($data['email'])))->first();
        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            return $this->Error('邮箱或密码错误');
        }
        Auth::guard('web')->login($user, true);
        $request->session()->regenerate();
        app(ApiKeyProvisioner::class)->ensureDefaultForUser($user);
        return $this->Success(['user_id' => $user->id], '登录成功');
    }

    public function referralRedirect(Request $request, string $code): RedirectResponse
    {
        $referrer = User::query()
            ->where('referral_code', strtoupper($code))
            ->first();

        if ($referrer) {
            $request->session()->put('referral_code', $referrer->referral_code);
        }

        return redirect('/user#/account/login');
    }

    public function getCode(Request $request): JsonResponse
    {
        abort_unless(config('app.sms_login_enabled'), 404);
        $rules = [
            'phone' => 'required|regex:/^1[3-9]\d{9}$/',
            'key' => 'required',
        ];

        if (config('aliyun.captcha.enabled')) {
            $rules['captcha_verify'] = 'required';
        }

        $validated = $request->validate($rules, [
            'phone.required' => '请输入手机号',
            'phone.regex' => '手机号格式不正确',
            'captcha_verify.required' => '验证码错误',
            'key.required' => '登录失败',
        ]);

        $phone = $validated['phone'];
        $captchaVerify = (string) ($validated['captcha_verify'] ?? '');
        $key = $validated['key'];

        try {
            $aesKey = $this->decryptAesKey($key);
            if (! $aesKey) {
                return $this->Error('登录失败，请刷新页面后重试');
            }

            if (config('aliyun.captcha.enabled') && ! $this->verifyCaptcha($captchaVerify)) {
                return $this->Error('验证码验证失败');
            }

            if (Cache::get(CacheKey::UserLoginSendCodeLock.$phone)) {
                return $this->Error('验证码已发送，请 60 秒后重试');
            }

            $purpose = User::query()->where('phone', $phone)->exists() ? 'login' : 'reg';
            $smsCode = (string) random_int(1000, 9999);
            $this->sendSmsCode($phone, $smsCode, $purpose);

            Cache::put(CacheKey::UserLoginSendCodeLock.$phone, true, 60);
            Cache::put(CacheKey::UserLoginSendCode.$phone, [
                'code' => $smsCode,
                'aes_key' => $aesKey,
                'purpose' => $purpose,
            ], 600);

            return $this->Success([
                'purpose' => $purpose,
            ]);
        } catch (\Throwable $e) {
            Log::error($e->getMessage()."\r\n".$e->getTraceAsString());

            return $this->Error('短信发送失败，请稍后重试或联系管理员');
        }
    }

    public function login(Request $request): JsonResponse
    {
        abort_unless(config('app.sms_login_enabled'), 404);
        try {
            $validated = $request->validate([
                'phone' => 'required|regex:/^1[3-9]\d{9}$/',
                'code' => 'required|array',
            ], [
                'phone.required' => '请输入手机号',
                'phone.regex' => '手机号格式不正确',
                'code.required' => '请输入验证码',
                'code.array' => '请输入验证码',
            ]);

            $phone = $validated['phone'];
            $code = $validated['code'];
            $referralCode = $request->session()->get('referral_code');

            $cachedCode = Cache::get(CacheKey::UserLoginSendCode.$phone);
            if (! $cachedCode) {
                return $this->Error('验证码错误或已过期');
            }

            $plainCode = $this->decryptSmsCode($code, $cachedCode['aes_key'] ?? null);
            if ($plainCode === false || $plainCode !== (string) ($cachedCode['code'] ?? '')) {
                return $this->Error('验证码错误');
            }

            $isNewUser = false;
            $user = User::query()->where('phone', $phone)->first();
            if (! $user) {
                $user = User::RegisterNewUser($phone, substr($phone, 0, 3).'****'.substr($phone, -4));
                $isNewUser = true;
            }

            if ($isNewUser) {
                app(ReferralService::class)->bindReferrerByCode($user, $referralCode);
            }

            Cache::forget(CacheKey::UserLoginSendCode.$phone);
            $request->session()->forget('referral_code');

            Auth::guard('web')->login($user, true);
            $request->session()->regenerate();
            app(ApiKeyProvisioner::class)->ensureDefaultForUser($user);

            return $this->Success([
                'user_id' => $user->id,
                'phone' => $user->phone,
                'nick_name' => $user->nick_name,
                'group_id' => $user->group_id,
                'referrer_user_id' => $user->referrer_user_id,
                'referral_reward_total' => (float) ($user->referral_reward_total ?? 0),
                'referral_code' => $user->referral_code,
                'share_link' => $this->shareLink($request, $user),
            ], '登录成功');
        } catch (\Throwable $exception) {
            return $this->Error($exception->getMessage());
        }
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();

        return $this->Success(null, '登出成功');
    }

    public function info(Request $request): JsonResponse
    {
        $user = $request->user('web');

        if (! $user) {
            return $this->NeedLogin();
        }

        app(ApiKeyProvisioner::class)->ensureDefaultForUser($user);

        $group = null;
        if ($user->group_id) {
            $group = UserGroup::find($user->group_id);
        }

        $wallet = $user->wallet;

        return $this->Success([
            'user_id' => $user->id,
            'phone' => $user->phone,
            'email' => $user->email,
            'has_password' => (bool) $user->password,
            'nick_name' => $user->nick_name,
            'created_at' => $user->created_at->format(DATE_W3C),
            'group_id' => $user->group_id,
            'group_name' => $user->group_id ? ($group?->name ?? '注册会员') : '注册会员',
            'referrer_user_id' => $user->referrer_user_id,
            'referral_reward_total' => (float) ($user->referral_reward_total ?? 0),
            'referral_code' => $user->referral_code,
            'share_link' => $this->shareLink($request, $user),
            'wallet' => [
                'balance' => $wallet->balance ?? 0,
                'workflow_points' => $wallet->workflow_points ?? 0,
            ],
        ]);
    }

    public function referrals(Request $request): JsonResponse
    {
        $user = $request->user('web');
        if (! $user) {
            return $this->NeedLogin();
        }

        $referrals = User::query()
            ->where('referrer_user_id', $user->id)
            ->latest()
            ->paginate((int) $request->input('per_page', 20));

        return $this->Success([
            'list' => collect($referrals->items())->map(function (User $item) {
                return [
                    'id' => $item->id,
                    'phone' => $item->phone,
                    'nick_name' => $item->nick_name,
                    'created_at' => optional($item->created_at)->format(DATE_W3C),
                ];
            })->values(),
            'total' => $referrals->total(),
            'current_page' => $referrals->currentPage(),
            'last_page' => $referrals->lastPage(),
        ]);
    }

    private function decryptAesKey(string $key): ?string
    {
        $privateKey = openssl_get_privatekey(config('app.transport_crypto_private_key'));
        if (! $privateKey) {
            return null;
        }

        $ok = openssl_private_decrypt(base64_decode($key), $aesKey, $privateKey, OPENSSL_PKCS1_OAEP_PADDING);

        return $ok ? $aesKey : null;
    }

    private function verifyCaptcha(string $captchaVerify): bool
    {
        $client = new Captcha(new Config([
            'accessKeyId' => config('aliyun.captcha.accesskey_id'),
            'accessKeySecret' => config('aliyun.captcha.accesskey_secret'),
            'endpoint' => 'captcha.cn-shanghai.aliyuncs.com',
            'connectTimeout' => 5000,
            'readTimeout' => 5000,
        ]));

        $request = new VerifyIntelligentCaptchaRequest([
            'sceneId' => config('aliyun.captcha.sceneid.login'),
            'captchaVerifyParam' => $captchaVerify,
        ]);

        $response = $client->verifyIntelligentCaptcha($request);

        return (bool) ($response->body->result->verifyResult ?? false);
    }

    private function sendSmsCode(string $phone, string $smsCode, string $purpose): void
    {
        if (config('aliyun.sms.debug')) {
            Log::debug("User {$purpose} sms code for {$phone}: {$smsCode}");

            return;
        }

        $templateCode = config("aliyun.sms.template_code.{$purpose}")
            ?: config('aliyun.sms.template_code.checkcode');

        if (! $templateCode) {
            throw new \RuntimeException('短信模板未配置');
        }

        $client = new Dysmsapi(new Config([
            'accessKeyId' => config('aliyun.sms.accesskey_id'),
            'accessKeySecret' => config('aliyun.sms.accesskey_secret'),
            'endpoint' => 'dysmsapi.aliyuncs.com',
            'connectTimeout' => 5000,
            'readTimeout' => 5000,
        ]));

        $client->sendSms(new SendSmsRequest([
            'signName' => config('aliyun.sms.sign_name'),
            'templateCode' => $templateCode,
            'phoneNumbers' => $phone,
            'templateParam' => json_encode([
                'code' => $smsCode,
            ]),
        ]));
    }

    private function decryptSmsCode(array $code, ?string $aesKey): string|false
    {
        if (! $aesKey || empty($code['data']) || empty($code['iv'])) {
            return false;
        }

        return openssl_decrypt(
            data: base64_decode($code['data']),
            cipher_algo: 'aes-256-cbc',
            passphrase: base64_decode($aesKey),
            options: OPENSSL_RAW_DATA,
            iv: base64_decode($code['iv'])
        );
    }

    private function shareLink(Request $request, User $user): string
    {
        $code = app(ReferralService::class)->ensureCode($user);

        return rtrim($request->getSchemeAndHttpHost(), '/').'/r/'.$code;
    }
}

