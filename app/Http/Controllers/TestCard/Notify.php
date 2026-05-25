<?php
namespace App\Http\Controllers\TestCard;
use App\Exceptions\RunException;
use App\Models\TestCard;
use App\Models\TestGoods;
use App\Services\TestServerApi;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class Notify
{
    public function index(Request $request)
    {
        $type = $request->input('type');
        $key = $request->post('key');
        $time = $request->post('time');
        $data = $request->post('data');
        $sign = $request->post('sign');

        if ($type != 'test' && $type != 'report') return response('fail', 401);
        if (empty($key) || empty($time) || empty($data) || empty($sign)) return response('args miss', 401);

        $lock = Cache::lock('testcard.notify', 120);
        try {
            try {
                $lock->block(30);
            } catch (LockTimeoutException $e) {
                throw new RunException('系统超时，请稍后重试');
            }

            // 解码验证api数据
            $api = new TestServerApi();
            $res = $api->dedata($key, $time, $data, $sign);
            if (empty($res['test_id']) && empty($res['report_id'])) throw new RunException('参数缺失');

            // 查询卡数据
            $card_q = TestCard::query();
            if (!empty($res['test_id'])) {
                $card_q->where('api_test_id', $res['test_id']);
            } else {
                $card_q->where('api_report_id', $res['report_id']);
            }
            $card = $card_q->first();

            // 处理
            if ($type == 'test') {
                // 标记完成
                if (!$card->test_finish) {
                    $card->test_finish = true;
                }
                // 注册报告
                if (!$card->api_report_id) {
                    $goods = TestGoods::find($card->goods_id);
                    if (!$goods || empty($goods->goods_option[$card->goods_version])) throw new RunException('测评产品设置异常');
                    $reg = $api->register_report(
                        $card->api_test_id,
                        $goods->goods_option[$card->goods_version]['report']
                    );
                    // 记录
                    $card->api_report_id = $reg['report_id'];
                    if ($reg['handle']) $card->report_finish = true;
                    $card->save();
                }
                return redirect()->to('/testcard#/');
            } else {
                $card->report_finish = true;
                $card->save();
                return response('ok', 200);
            }
        } catch (RunException $e) {
            $e->log(Log::channel('daily'), 'error', self::class);
            return response($e->getMessage(), 401);
        } catch (\Exception $exception) {
            Log::channel('daily')->error($exception->getMessage()."\r\n".$exception->getTraceAsString());
            return response($exception->getMessage(), 401);
        } finally {
            // 释放锁
            $lock->release();
        }
    }
}
