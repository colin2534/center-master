<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class GoodsPackage extends Model
{
    /**
     * 可批量赋值的属性
     *
     * @var array
     */
    protected $fillable = [
        'title',
        'detail',
        'goods',
        'group_price',
        'is_enable',
        'note',
    ];

    /**
     * 获取应转换的属性
     */
   protected $casts = [
       'goods' => 'json',
       'group_price' => 'json',
       'is_enable' => 'boolean',
   ];

    /**
     * 默认属性值
     *
     * @var array
     */
    protected $attributes = [
        'goods' => '[]',
        'group_price' => '[]',
        'is_enable' => true,
    ];

    /**
     * @property $goods
     * 格式：[
     *   {goods_id: 1, num: 1},
     *   ...
     * ]
     */

    /**
     * 获取商品包价格（根据用户组）
     *
     * @param  int|null  $groupId  用户组 ID
     * @return float 价格
     */
    public function getPriceForGroup(?int $groupId): float
    {
        $groupId = $groupId ?? 0;

        if (isset($this->group_price[$groupId])) {
            return (float) $this->group_price[$groupId];
        }

        // 返回默认价格（用户组 0）
        return (float) ($this->group_price[0] ?? 0);
    }
}
