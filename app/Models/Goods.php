<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 商品模型
 *
 * @property int $id
 * @property string $name 商品名称
 * @property string $goods_type 商品类型
 * @property array|null $goods_data 商品类型扩展数据
 * @property string|null $note 内部备注
 */
class Goods extends Model
{
    /**
     * 可批量赋值的属性
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'goods_type',
        'goods_data',
        'note',
    ];

    /**
     * 获取应转换的属性
     */
    protected function casts(): array
    {
        return [
            'goods_data' => 'array',
        ];
    }

    /**
     * 默认属性值
     *
     * @var array
     */
    protected $attributes = [
        'goods_data' => '[]',
    ];

    /// $goods_data 数据格式：
    /// goods_type==TestCard
    /// array {
    ///     test_goods_id: string,
    ///     expired_at: int,
    ///     note: string
    /// }
    ///
    /// goods_type==Material
    /// array { }
    ///

    const array TypeSet = [
        'TestCard' => [
            'name' => '测评卡（非实体卡）',
            'class' => '\App\Services\Shop\GoodsTypes\goodsType_TestCard',
            'needSendPackage' => true,
        ],
        'Material' => [
            'name' => '手册／物料',
            'class' => '\App\Services\Shop\GoodsTypes\goodsType_Material',
            'needSendPackage' => false,
        ],
    ];
}
