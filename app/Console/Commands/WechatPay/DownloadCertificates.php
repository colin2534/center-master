<?php
namespace App\Console\Commands\WechatPay;

use App\Models\OrderMerchant;
use App\Services\Payment\WechatPaySDK2;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class DownloadCertificates extends Command
{
    protected $signature = 'wechatpay:download-certificates';

    protected $description = '下载微信支付平台证书到本地存储';

    public function handle()
    {
        $list = OrderMerchant::query()
            ->where('status', 1)
            ->whereNotNull('wx_mchid')
            ->where('wx_verify_type', 0)
            ->get();
        foreach ($list as $mch) {
            echo '获取：',$mch->name, ' 平台证书', PHP_EOL;
            try {
                $sdk = new WechatPaySDK2($mch);
                $body = $sdk->api('/v3/certificates', 'GET', null, false, false);
                foreach ($body['data'] as $cert_endata) {
                    echo '解密并写入证书：', $cert_endata['serial_no'];
                    $disk = Storage::disk('local');
                    if (! $disk->exists('wxcert/'.$cert_endata['serial_no'].'.pem')) {
                        // 尝试解密
                        $dedata = $sdk->v3dedata(
                            $cert_endata['encrypt_certificate']['ciphertext'],
                            $cert_endata['encrypt_certificate']['nonce'],
                            $cert_endata['encrypt_certificate']['associated_data']
                        );
                        if ($dedata === false) {
                            echo ' 失败！', PHP_EOL;
                        } else {
                            echo '写入证书：', $cert_endata['serial_no'], ' ';
                            $disk->put('wxcert/'.$cert_endata['serial_no'].'.pem', $dedata);
                        }
                    } else {
                        echo '文件已存在，跳过', PHP_EOL;
                    }
                }
            } catch (\Exception $e) {
                Log::error($e);
                echo $e->getMessage(), PHP_EOL, $e->getTraceAsString();
            }
        }
    }
}
