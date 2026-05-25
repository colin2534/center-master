<?php

namespace App\Services\Payment;

use App\Exceptions\RunException;
use App\Models\OrderMerchant;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Storage;

class WechatPaySDK2
{
    protected string $api_url;

    public bool $debug = false;

    protected OrderMerchant $merchant;

    public function __construct(OrderMerchant $merchant, $api_url = 'https://api.mch.weixin.qq.com')
    {
        $this->merchant = $merchant;
        $this->api_url = $api_url;
    }

    /**
     * 对当前请求签名
     *
     * @param  string  $method  GET,POST,PUT
     * @param  string  $path  /v3/xxx/xxx?xxx=xxx
     * @param  string  $require_body  {"xx":"xx"}
     * @return string
     *
     * @throws RunException
     */
    public function RequireSign(string $method, string $path, string $require_body = '')
    {
        if (! in_array($method, ['GET', 'POST', 'PUT'])) {
            throw new RunException('method 类型不被接受');
        }
        $time = time();
        $nonce_str = \Illuminate\Support\Str::random(32);
        $val_str = $method."\n"
            .$path."\n"
            .$time."\n"
            .$nonce_str."\n"
            .$require_body."\n";
        $private = openssl_get_privatekey($this->merchant->wx_private_cert);
        if (! $private) {
            throw new RunException('加载私钥错误');
        }
        if (! openssl_sign($val_str, $signature, $private, 'sha256WithRSAEncryption')) {
            throw new RunException('对数据签名发生错误');
        }

        return 'WECHATPAY2-SHA256-RSA2048 mchid="'.$this->merchant->wx_mchid.'",nonce_str="'.$nonce_str.'",timestamp="'.$time.'",signature="'.base64_encode($signature).'",serial_no="'.$this->merchant->wx_cert_serial_no.'"';
    }

    /**
     * @param  string  $path  /v3/xxx/xxx?xxx=xxx
     * @param  string  $method  GET,POST,PUT
     * @param  array|null  $post_data
     * @return string|array|null|bool
     *
     * @throws RunException
     * @throws GuzzleException
     */
    public function api($path, $method, $post_data = null, $get_source = false, $responseSignCheck = true)
    {
        $options = [
            'headers' => [
                'Accept' => 'application/json',
            ],
            'debug' => $this->debug ? fopen('php://stderr', 'w') : false,
            'http_errors' => false,
        ];
        if ($method == 'POST') {
            $require_body = json_encode($post_data);
            $options['headers']['Content-Type'] = 'application/json; charset=utf-8';
            $options['body'] = $require_body;
        } elseif ($method == 'GET') {
            $require_body = '';
        } else {
            throw new RunException('未知method');
        }
        $options['headers']['Authorization'] = $this->RequireSign($method, $path, $require_body);

        $client = new Client([
            'timeout' => 20,
        ]);
        $require = $client->request($method, $this->api_url.$path, $options);

        $http_header = $require->getHeaders();
        $http_code = $require->getStatusCode();
        $contents = $require->getBody()->getContents();

        switch ($http_code) {
            case 200:
                if (
                    $responseSignCheck
                    && ! $this->responseSignCheck(
                        $contents,
                        $http_header['Wechatpay-Nonce'][0],
                        $http_header['Wechatpay-Serial'][0],
                        $http_header['Wechatpay-Timestamp'][0],
                        $http_header['Wechatpay-Signature-Type'][0],
                        $http_header['Wechatpay-Signature'][0]
                    )
                ) {
                    throw new RunException('微信支付平台响应数据签名校验错误！');
                }
                if ($get_source) {
                    return $contents;
                } else {
                    $arr = json_decode($contents, true);
                    if ($arr === false) {
                        throw new RunException('无法解析微信支付平台响应数据：'.$contents);
                    }

                    return $arr;
                }
            case 201:
                return true;
            default:
                $arr = json_decode($contents, true);
                throw new RunException('微信支付接口请求错误：'.$arr['message'].', code:'.$arr['code'].', http_code:'.$http_code);
        }
    }

    /**
     * @return false|int
     *
     * @throws RunException
     */
    public function responseSignCheck($body, $nonce, $serial, $timestamp, $signature_type, $signature)
    {
        // 签名有效期10分钟
        if (($timestamp + 600) < time()) {
            throw new RunException('签名已过期', [], 30006);
        }
        if ($signature_type == 'WECHATPAY2-SHA256-RSA2048') {
            // 读取平台证书
            if ($this->merchant->wx_verify_type == 1) {
                $cert_file = $this->merchant->wx_public_key;
            } else {
                $cert_file = Storage::disk('local')->get('wxcert/'.strtoupper($serial).'.pem');
            }
            if (! $cert_file) {
                throw new RunException('平台证书未正确设置！', [], 30004);
            }

            $publicKey = openssl_get_publickey($cert_file);
            if ($publicKey === false) {
                throw new RunException('无法读取平台证书！', [], 30005);
            }

            return openssl_verify($timestamp."\n".$nonce."\n".$body."\n", base64_decode($signature), $publicKey, \OPENSSL_ALGO_SHA256);
        } else {
            throw new RunException('不支持的签名协议', [], 30003);
        }
    }

    /**
     * @return string
     *
     * @throws RunException
     */
    public function v3dedata($ciphertext, $nonce, $associated_data)
    {
        $ciphertext = base64_decode($ciphertext);
        $ctext = substr($ciphertext, 0, -16);
        $authTag = substr($ciphertext, -16);
        $result = \openssl_decrypt(
            $ctext,
            'aes-256-gcm',
            $this->merchant->wx_api_v3_key,
            \OPENSSL_RAW_DATA,
            $nonce,
            $authTag,
            $associated_data
        );
        if ($result === false) {
            throw new RunException('数据解密失败');
        } else {
            return $result;
        }
    }

    /**
     * @param  string  $appid  微信小程序 appid
     * @return array
     *
     * @throws RunException
     */
    public function wxmp_jssdk_paysign($appid, $prepay_id)
    {
        $return = [
            'appId' => $appid,
            'timeStamp' => (string) time(),
            'nonceStr' => \Illuminate\Support\Str::random(32),
            'package' => 'prepay_id='.$prepay_id,
            'signType' => 'RSA',
        ];
        $sign_txt = $appid."\n"
            .$return['timeStamp']."\n"
            .$return['nonceStr']."\n"
            .$return['package']."\n";
        $private = openssl_get_privatekey($this->merchant->wx_private_cert);
        if (! $private) {
            throw new RunException('加载私钥错误');
        }
        if (! openssl_sign($sign_txt, $signature, $private, 'sha256WithRSAEncryption')) {
            throw new RunException('对数据签名发生错误');
        }
        $return['paySign'] = base64_encode($signature);

        return $return;
    }
}
