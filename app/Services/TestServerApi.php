<?php
namespace App\Services;

use App\Exceptions\RunException;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TestServerApi
{
    public $api_path = '';
    public $app_id = '';
    public $app_key = '';

    public function __construct() {
        $this->app_id = \config('testcard.appid');
        $this->app_key = \config('testcard.appkey');
        $this->api_path = \config('testcard.api_srv');
    }

    public function endata($data=[], $etime=60)
    {
        $key = Str::random(32);
        $time = time() + $etime;
        $data = base64_encode(json_encode($data));
        $sign = hash('sha256', $this->app_key . $key . $time . $data);
        return ['app_id'=>$this->app_id, 'key'=>$key, 'time'=>$time, 'data'=>$data, 'sign'=>$sign];
    }

    /**
     * @throws RunException
     */
    public function dedata($key, $time, $data, $sign) {
        if (!$key || !$time || !$data || !$sign) throw new RunException('缺少参数');
        if ($time > time()) {
            $hash = hash('sha256', $this->app_key . $key . $time . $data);
            if ($hash == $sign) {
                $dedata = json_decode(base64_decode($data), true);
                if(!$dedata) throw new RunException('无法解析接口数据', ['key'=>$key, 'time'=>$time, 'data'=>$data, 'sign'=>$sign]);
                return $dedata;
            } else {
                throw new RunException('签名错误', ['key'=>$key, 'time'=>$time, 'data'=>$data, 'sign'=>$sign]);
            }
        } else {
            throw new RunException('签名超时', ['key'=>$key, 'time'=>$time, 'data'=>$data, 'sign'=>$sign]);
        }
    }

    /**
     * post文件上传: multipart=>[ ['name'=>'','contents'=>'' ] ]<br>
     * post表单: form_params=>['key'=>val]<br>
     * get query: query=>['key'=>val]
     * @param string $path
     * @param string $method GET,POST,PUT
     * @param array $options
     * @throws RunException
     */
    public function api(string $path, string $method, array $options = []) {
        try {
            $options['http_errors'] = false;
            if (config('app.env') == 'local') $options['verify'] = resource_path('cert/cacert.pem');

            $client = new Client([
                'timeout'=>20,
                'base_uri'=>$this->api_path
            ]);
            $require = $client->request($method, $this->api_path . $path, $options);

            $http_code = $require->getStatusCode();
            $http_body = $require->getBody()->getContents();

            switch ($http_code) {
                case 200:
                    $response = json_decode(str_replace("\xEF\xBB\xBF", '', $http_body), true, 512, JSON_BIGINT_AS_STRING);
                    if ($response === false || $response === null) {
                        throw new RunException('无法解析响应数据' , [
                            'body'=>$http_body
                        ]);
                    }
                    if($response['io']) {
                        return $this->dedata($response['data']['key'], $response['data']['time'], $response['data']['data'], $response['data']['sign']);
                    } else {
                        throw new RunException('测评系统api接口异常', [
                            'body'=>$http_body
                        ]);
                    }
                default:
                    throw new RunException('http响应状态异常', [
                        'http_code'=>$http_code,
                        'http_body'=>$http_body
                    ]);
            }
        } catch (RunException $e) {
            $e->log(Log::channel('error'), 'error', self::class.'@api');
            throw $e;
        }
    }

    public function register_test($test, $name, $gender, $age, $edu)
    {
        if($name && mb_strlen($name, 'utf-8') > 16)
            throw new RunException('名字长度1-32位' );
        if($gender != 1 and $gender != 2)
            throw new RunException('性别选择错误');
        if($age < 1 || $age > 99)
            throw new RunException('年龄范围1-99');
        if($edu < 1 || $edu > 7)
            throw new RunException('学历选择错误' );

        $req_data = [
            'test'=>$test,
            'gender'=>$gender,
            'age'=>$age,
            'edu'=>$edu,
            'name'=>$name,
            'url_id'=> \config('testcard.test_complete_back')
        ];
        return $this->api('?m=api&c=register_test&request_type=POST', 'POST', [
            'form_params'=>$this->endata($req_data)
        ]);
    }
    public function start_test_url($test_id)
    {
        $endata = $this->endata(['test_id'=>$test_id], 7200);
        return $this->api_path . '?m=test&app_id=' . $endata['app_id'] . '&key=' . $endata['key'] . '&time=' . $endata['time'] . '&data=' . urlencode($endata['data']) . '&sign=' . $endata['sign'];
    }

    public function register_report($test_id, $report)
    {
        $req_data = [
            'test_id'=>$test_id,
            'report'=>$report,
            'url_id'=> \config('testcard.report_complete_notify')
        ];
        return $this->api('?m=api&c=register_report&request_type=POST', 'POST', [
            'form_params'=>$this->endata($req_data)
        ]);
    }

    public function report($report_id, $type=null, $diy_logo=null) {
        $endata = $this->endata(['report_id'=>$report_id, 'type'=>$type, 'diy_logo'=>$diy_logo], 7200);
        return $this->api_path . '?m=report&app_id=' . $endata['app_id'] . '&key=' . $endata['key'] . '&time=' . $endata['time'] . '&data=' . urlencode($endata['data']) . '&sign=' . $endata['sign'];
    }
}
