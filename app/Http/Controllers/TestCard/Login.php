<?php

namespace App\Http\Controllers\TestCard;

use AlibabaCloud\SDK\Captcha\V20230305\Captcha;
use AlibabaCloud\SDK\Captcha\V20230305\Models\VerifyIntelligentCaptchaRequest;
use App\Http\Controllers\Controller;
use App\Models\TestCard;
use Carbon\Carbon;
use Darabonba\OpenApi\Models\Config;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class Login extends Controller
{
    public function index(Request $request)
    {
        $captcha_verify = $request->json('captcha_verify');
        $tcid = $request->json('tcid');
        $tcpw = $request->json('tcpw');
        if (empty($captcha_verify)) {
            return $this->Error('请输入验证码');
        }
        if (empty($tcid) || empty($tcpw)) {
            return $this->Error('请输入测评卡号密码');
        }

        try {
            // 阿里云验证码检验
            $config = new Config([
                'accessKeyId' => \config('aliyun.captcha.accesskey_id'),
                'accessKeySecret' => \config('aliyun.captcha.accesskey_secret'),
                'endpoint' => 'captcha.cn-shanghai.aliyuncs.com',
                'connectTimeout' => 5000,
                'readTimeout' => 5000,
            ]);
            $client = new Captcha($config);
            $req = new VerifyIntelligentCaptchaRequest([
                'sceneId' => \config('aliyun.captcha.sceneid.testcard_login'),
                'captchaVerifyParam' => $captcha_verify,
            ]);
            $resp = $client->verifyIntelligentCaptcha($req);
            if (! $resp->body->result->verifyResult) {
                return $this->Error('登录失败，验证码错误');
            }
            // 读取卡信息，验证密码，检查是否过期
            $card = TestCard::find($tcid);
            if (! $card) {
                return $this->Error('测评卡号错误');
            }
            if ($tcpw !== $card->password) {
                return $this->Error('测评卡密码错误');
            }
            if ($card->expired_at !== null && $card->expired_at->isBefore(Carbon::now())) {
                return $this->Error('测评卡已过期');
            }
            // 一切正常，登录
            Auth()->guard('testcard')->login($card, true);
            $request->session()->regenerate();

            return $this->success('', '登录成功');
        } catch (\Exception $exception) {
            return $this->Error($exception->getMessage());
        }
    }

    public function logout(Request $request)
    {
        Auth::guard('testcard')->logout();
        $request->session()->invalidate();

        return $this->success('');
    }
}
