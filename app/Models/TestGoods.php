<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class TestGoods extends Model
{
    protected $casts = [
        'goods_option' => 'json',
        'info_limit' => 'json',
    ];
    protected $attributes = [
        'goods_option' => '[]',
        'info_limit' => '[]',
    ];
}
