<?php
namespace App\Models;

use App\Exceptions\RunException;
use Carbon\Carbon;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;

class TestCard extends Model implements AuthenticatableContract
{
    use Authenticatable;
    protected $casts = [
        'user_info' => 'json',
        'exchange_log' => 'json',
        'expired_at' => 'datetime',
        'view_report' => 'boolean'
    ];
    protected $attributes = [
        'user_info' => '[]',
        'exchange_log' => '[]'
    ];


    /**
     * 创建新的测评卡
     * @param int $user_id
     * @param int $nb 生成多少张
     * @param int $goods_id 哪个测评产品
     * @param bool $view_report 是否可查看报告
     * @param int|null $group_id 绑定分组
     * @param Carbon|null $expired_at 过期时间，不设置则长期有效
     * @param string $note 备注信息
     * @return array(卡号, 密码)[]
     * @throws RunException
     */
    public static function createNewCard(
        int $user_id,
        int $nb,
        int $goods_id,
        bool $view_report=true,
        ?int $group_id=null,
        ?Carbon $expired_at=null,
        string $note=''
    ): array {
        $goods = TestGoods::find($goods_id);
        if (!$goods) throw new RunException('测评产品不存在');

        $card = [];
        for ($i = 0; $i < $nb; $i++) {
            $new = new self();
            $new->user_id = $user_id;
            $new->password = mt_rand(100000, 999999);
            $new->view_report = $view_report;
            $new->goods_id = $goods->id;
            if (!empty($group_id)) $new->group_id = $group_id;
            if (!empty($expired_at)) $new->expired_at = $expired_at;
            if (!empty($note)) $new->note = $note;
            $new->save();
            $card[] = [$new->id, $new->password];
        }

        return $card;
    }
}
