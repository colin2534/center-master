<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 订单收款商户模型
 *
 * @property int $id
 * @property string $name 商户名称
 * @property int $status 状态：0=禁用，1=启用
 * @property string|null $wx_mchid 微信支付商户号
 * @property string|null $wx_appid 微信支付应用 AppID
 * @property string|null $wx_api_v3_key 微信支付 API v3 密钥
 * @property string|null $wx_cert_serial_no 微信支付证书序列号
 * @property string|null $wx_private_cert 微信支付商户私钥证书
 * @property string|null $wx_public_key 微信支付公钥
 * @property int $wx_verify_type 微信支付验签方式：0=平台证书，1=微信支付公钥
 * @property string|null $alipay_app_id 支付宝应用 AppID
 * @property string|null $alipay_sign_type 支付宝签名类型
 * @property string|null $alipay_private_key 支付宝应用私钥
 * @property string|null $alipay_public_key 支付宝公钥
 * @property string|null $note 备注
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class OrderMerchant extends Model
{
    /**
     * 可批量赋值的属性
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'status',
        'wx_mchid',
        'wx_appid',
        'wx_api_v3_key',
        'wx_cert_serial_no',
        'wx_private_cert',
        'wx_public_key',
        'wx_verify_type',
        'alipay_app_id',
        'alipay_sign_type',
        'alipay_private_key',
        'alipay_public_key',
        'note',
    ];

    /**
     * 获取应转换的属性
     */
    protected function casts(): array
    {
        return [
            'status' => 'integer',
        ];
    }

    /**
     * 状态：禁用
     */
    const STATUS_DISABLED = 0;

    /**
     * 状态：启用
     */
    const STATUS_ENABLED = 1;

    /**
     * 微信支付验签方式：平台证书
     */
    const WX_VERIFY_TYPE_CERT = 0;

    /**
     * 微信支付验签方式：微信支付公钥
     */
    const WX_VERIFY_TYPE_PUBLIC_KEY = 1;

    /**
     * 获取商户列表
     */
    const StatusList = [
        self::STATUS_DISABLED => '禁用',
        self::STATUS_ENABLED => '启用',
    ];

    /**
     * 获取微信支付验签方式列表
     */
    const WxVerifyTypeList = [
        self::WX_VERIFY_TYPE_CERT => '平台证书',
        self::WX_VERIFY_TYPE_PUBLIC_KEY => '微信支付公钥',
    ];

    /**
     * 获取该商户的微信支付配置
     */
    public function getWxConfig(): array
    {
        return [
            'mchid' => $this->wx_mchid,
            'appid' => $this->wx_appid,
            'api_v3_key' => $this->wx_api_v3_key,
            'cert_serial_no' => $this->wx_cert_serial_no,
            'private_cert' => $this->wx_private_cert,
            'public_key' => $this->wx_public_key,
            'verify_type' => $this->wx_verify_type ?? self::WX_VERIFY_TYPE_CERT,
        ];
    }

    /**
     * 获取该商户的支付宝配置
     */
    public function getAlipayConfig(): array
    {
        return [
            'app_id' => $this->alipay_app_id,
            'sign_type' => $this->alipay_sign_type ?? 'RSA2',
            'private_key' => $this->alipay_private_key,
            'public_key' => $this->alipay_public_key,
        ];
    }

    /**
     * 检查微信支付是否配置
     */
    public function hasWxConfig(): bool
    {
        return ! empty($this->wx_mchid) && ! empty($this->wx_appid);
    }

    /**
     * 检查支付宝是否配置
     */
    public function hasAlipayConfig(): bool
    {
        return ! empty($this->alipay_app_id) && ! empty($this->alipay_private_key);
    }
}
