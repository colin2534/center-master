<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 用户组模型
 *
 * @property int $id
 * @property string $name 用户组名称
 */
class UserGroup extends Model
{
    /**
     * 可批量赋值的属性
     *
     * @var array
     */
    protected $fillable = [
        'name',
    ];

    /**
     * 关联用户
     */
    public function users(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(User::class, 'group_id');
    }
}
