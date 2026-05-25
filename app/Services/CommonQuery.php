<?php
namespace App\Services;

use App\Models\Goods;
use App\Models\Order;
use App\Models\TestGoods;

class CommonQuery
{
    /** @var Goods[] */
    public array $good = [];
    public function GetGoods(int $id): Goods|null {
        if (!array_key_exists($id, $this->good)) $this->good[$id] = Goods::find($id);
        return $this->good[$id];
    }

    /** @var Order[] */
    public array $order = [];
    public function GetOrders(int $id): Order|null {
        if (!array_key_exists($id, $this->order)) $this->order[$id] = Order::find($id);
        return $this->order[$id];
    }

    /** @var TestGoods[] */
    public array $test_good = [];
    public function GetTestGoods(int $id): TestGoods|null {
        if (!array_key_exists($id, $this->test_good)) $this->test_good[$id] = TestGoods::find($id);
        return $this->test_good[$id];
    }

}
