<?php

namespace App\Http\Controllers\TestCard;
use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\TestGoods;
use App\Models\User;
use App\Services\TestServerApi;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class Index extends Controller
{
    public function index(Request $request)
    {
        $action = $request->input('action');

        $card = $request->user('testcard');
        $com = User::find($card->user_id); // 机构信息
        $goods = TestGoods::find($card->goods_id);

        if ($action == 'saveInfo') {
            // 验证基础字段格式（与 UserInfoForm.vue 的 handleSubmit 一致）
            $request->validate([
                'age' => 'required|array',
                'age.label' => 'required|string',
                'age.value' => 'required|integer|min:1|max:99',
                'gender' => 'required|array',
                'gender.label' => 'required|string',
                'gender.value' => 'required|integer|in:1,2',
                'edu' => 'required|array',
                'edu.label' => 'required|string',
                'edu.value' => 'required|integer|in:1,2,3,4,5,6,7,8,9,10,11,12',
                'province' => 'required|array',
                'province.label' => 'required|string',
                'province.value' => 'required|string',
                'province.key' => 'required|string',
                'city' => 'required|array',
                'city.label' => 'required|string',
                'city.value' => 'required|string',
                'city.key' => 'required|string',
                'area' => 'required|array',
                'area.label' => 'required|string',
                'area.value' => 'required|string',
                'area.key' => 'required|string',
            ]);

            // 验证学历是否在允许范围内
            $infoLimit = $goods->info_limit ?? [];
            if (!empty($infoLimit['edu'])) {
                if (!in_array($request->input('edu.value'), $infoLimit['edu'])) {
                    return $this->Error('学历选项不符合要求');
                }
            }

            // 验证自定义表单项格式 (other_*)
            foreach ($request->all() as $key => $value) {
                if (str_starts_with($key, 'other_')) {
                    if (!is_array($value) || !isset($value['label']) || !isset($value['value'])) {
                        return $this->Error("自定义表单项 {$key} 格式错误");
                    }
                }
            }

            // 构建 user_info 数据
            $userInfo = [
                'age' => $request->input('age'),
                'gender' => $request->input('gender'),
                'edu' => $request->input('edu'),
                'province' => $request->input('province'),
                'city' => $request->input('city'),
                'area' => $request->input('area'),
            ];

            // 处理自定义表单项 (other_*)
            foreach ($request->all() as $key => $value) {
                if (str_starts_with($key, 'other_')) {
                    $userInfo[$key] = $value;
                }
            }

            // 保存到 card
            $card->user_info = $userInfo;
            $card->save();
        }

        $return = [
            'goods' => [
                'name' => $goods->name, // 测评产品名称
                'info_limit' => $goods->info_limit, // 受测者填写资料限制
            ],
            'card' => [
                'id' => $card->id,
                'view_report' => $card->view_report, // 是否可看报告
                'api_test_id' => $card->api_test_id, // 测评记录编号
                'api_report_id' => $card->api_report_id, // 生成的报告编号
                'test_finish' => $card->test_finish, // 是否完成测评
                'report_finish' => $card->report_finish, // 报告是否生成
                'user_info' => $card->user_info, // 受测者信息
                'exchange_log' => $card->exchange_log, // 附带产品兑换记录
                'expired_at' => $card?->expired_at?->format(DATE_W3C) ?? null, // 过期日期
            ],
            'page' => [
                'testcard_logo' => $com->testcard_logo_file_id ? ( Attachment::find($com->testcard_logo_file_id)?->getPublicPath() ?? null ) : null, // 机构logo
                'testcard_info_form' => $com->testcard_info_form, // 机构定义的受测者信息表单
            ]
        ];

        return $this->Success($return);
    }
    private function eduTr(int $edu)
    {
        if ($edu < 7) {
            return 1;
        } else if ($edu < 10) {
            return 2;
        } else if ($edu < 13) {
            return 3;
        } else {
            return 4;
        }
    }
    public function startTest(Request $request)
    {
        $card = $request->user('testcard');
        $goods = TestGoods::find($card->goods_id);
        if (!$goods) return $this->Error('测评产品设置异常');

        $lock = Cache::lock('testcard.start', 120);
        try {
            try {
                $lock->block(30);
            } catch (LockTimeoutException $e) {
                throw new RunException('系统超时，请稍后重试');
            }
            $api = new TestServerApi();
            if ($card->api_report_id) return $this->Error('测评已完成');
            // 注册测评记录
            if (!$card->api_test_id) {
                // 读取记录产品版本
                $card->goods_version = $goods->goods_enable;
                if (!$goods->goods_enable) return $this->Error('测评产品 设置异常');
                $version = $goods->goods_option[$goods->goods_enable] ?? null;
                if (!$version) return $this->Error('测评产品设置 异常');
                // 注册
                $reg = $api->register_test(
                    $version['test'],
                    $card->id,
                    $card->user_info['gender']['value'],
                    $card->user_info['age']['value'],
                    $this->eduTr($card->user_info['edu']['value']),
                );
                $card->api_test_id = $reg['test_id'];
                $card->save();
            }
            // 返回测评url
            return $this->Success([
                'url' => $api->start_test_url($card->api_test_id),
            ]);
        } catch (\Exception $e) {
            return $this->Error($e->getMessage());
        } finally {
            // 释放锁
            $lock->release();
        }
    }
    public function report(Request $request)
    {
        $card = $request->user('testcard');
        if (!$card->report_finish) {
            return $this->Error('报告未生成');
        }
        $api = new TestServerApi();
        return $this->Success([
            'url' => $api->report($card->api_report_id)
        ]);
    }
}
