<?php
namespace App\Console\Commands\Develop;
use App\Models\UserGroup;
use Illuminate\Console\Command;

class GenerateFakeData extends Command
{
    protected $signature = 'dev:generate-fake-data';
    protected $description = '本地开发环境为数据库填充假数据';
    public function handle()
    {
        if (config('app.env') !== 'local') {
            $this->fail(new \Exception('只有开发环境只能使用此命令'));
        }

        // 创建帐号
        $phone = '132'.rand(00000000,99999999);
        $user = \App\Models\User::RegisterNewUser($phone, '*****');
        $user->archive_service = 1;
        $user->save();
        $user->wallet->balance = 10000;
        $user->wallet->save();
        echo "帐号已添加： UID：{$user->id}，手机号：{$user->phone}\r\n";

        // 创建测评产品
        $test = \App\Models\TestGoods::where('name', '接口测试')->first();
        if (!$test) {
            $test = new \App\Models\TestGoods();
            $test->name = '接口测试';
            $test->goods_option = [
                'v1' => [
                    'test' => 10000,
                    'report' => 10000,
                    'name' => '接口测试v1'
                ]
            ];
            $test->goods_enable = 'v1';
            $test->save();
        }
        echo "测评模块： 增加产品，编号：{$test->id}\r\n";

        // 用户组
        $group = UserGroup::where('name', '一级')->first();
        if (!$group) {
            $group = new \App\Models\UserGroup();
            $group->name = '一级';
            $group->save();
        }
        $group2 = UserGroup::where('name', '二级')->first();
        if (!$group2) {
            $group2 = new \App\Models\UserGroup();
            $group2->name = '二级';
            $group2->save();
        }

        $this->shop($test);
    }
    private function shop($test)
    {
        // 商店
        $goods = \App\Models\Goods::where('name', '测试测评')->first();
        if (!$goods) {
            $goods = new \App\Models\Goods();
            $goods->name = '测试测评';
            $goods->goods_type = 'TestCard';
            $goods->goods_data = [
                'test_goods_id' => $test->id,
            ];
            $goods->save();
        }
        $goods2 = \App\Models\Goods::where('name', '测试测评物料')->first();
        if (!$goods2) {
            $goods2 = new \App\Models\Goods();
            $goods2->name = '测试测评物料';
            $goods2->goods_type = 'Material';
            $goods2->goods_data = [
                'name' => '巴拉巴拉巴拉巴拉包手册',
            ];
            $goods2->save();
        }
        for ($i=0; $i<5; $i++) {
            $goods_pkg = \App\Models\GoodsPackage::where('title', '测试测评包'.$i)->first();
            if (!$goods_pkg) {
                $goods_pkg = new \App\Models\GoodsPackage();
                $goods_pkg->title = '测试测评包'.$i;
                $goods_pkg->detail = '介绍内容巴拉巴拉玻璃杯勒布朗';
                $goods_pkg->goods = [
                    [
                        'goods_id' => $goods->id,
                        'num' => 1
                    ],
                    [
                        'goods_id' => $goods2->id,
                        'num' => 2
                    ]
                ];
                $p = mt_rand(100, 500);
                $goods_pkg->group_price = [
                    0 => $p,
                    3 => $p * 0.7,
                    6 => $p * 0.4
                ];
                $goods_pkg->is_enable = true;
                $goods_pkg->save();
            }
        }
        echo "商店模块：测评卡{$goods->id} 物料{$goods2->id} 商品包{$goods_pkg->id}\r\n";
    }
}
