<?php
namespace App\Structs\OrderTransaction;
use App\Structs\Package;

/**
 * @method static AgentSharing InitPackage(array $data)
 */
class AgentSharing extends Package
{
    public $v = 2;
    public float $all_price = 0;
    public int $order_transaction_id = 0;
    public array $lvl_1 = [
        'user_id' => 0,
        'ratio' => 0, // 参数进攻参考，以金额为准
        'price' => 0,
        'user_transaction_id'=>0,
    ];
    public array $lvl_2 = [
        'user_id' => 0,
        'ratio' => 0,
        'price' => 0,
        'user_transaction_id' => 0,
    ];

    public function getPackage(): array
    {
        $p = parent::getPackage();
        $p['all_price'] = $this->all_price;
        $p['order_transaction_id'] = $this->order_transaction_id;
        $p['lvl_1'] = $this->lvl_1;
        $p['lvl_2'] = $this->lvl_2;
        return $p;
    }
    public function setPackage($data): void
    {
        parent::setPackage($data);
        $this->all_price = $data['all_price'];
        $this->order_transaction_id = $data['order_transaction_id'];
        $this->lvl_1 = $data['lvl_1'] + $this->lvl_1;
        $this->lvl_2 = $data['lvl_2'] + $this->lvl_2;
    }

    public function transform(string $action_type='user_0'): array
    {
        /** 一级代理或管理员 */
        if ($action_type == 'user_1' || $action_type == 'admin') {
            $pkg = $this->getPackage();

            $lvl2_user = \App\Models\User::find($this->lvl_2['user_id'])->first();
            $pkg['lvl_2']['nick_name'] = $lvl2_user->nick_name ?? '用户不存在';
            $pkg['lvl_2']['phone'] = $lvl2_user->phone ?? '用户不存在';

            if ($action_type == 'admin') {
                $lvl1_user = \App\Models\User::find($this->lvl_1['user_id'])->first();
                $pkg['lvl_1']['nick_name'] = $lvl1_user->nick_name ?? '用户不存在';
                $pkg['lvl_1']['phone'] = $lvl1_user->phone ?? '用户不存在';
            }

            return $pkg;
        } else if ($action_type == 'user_2') { // 二级代理
            return [
                'lvl_2'=>[
                    'price',
                    'user_transaction_id'
                ]
            ];
        } else { // 普通用户（不应出现这类型流水
            return [];
        }
    }
}
