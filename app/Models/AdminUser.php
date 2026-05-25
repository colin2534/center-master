<?php
namespace App\Models;

use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;

/**
 * 管理员用户模型类。
 *
 * 表示应用程序管理员用户的 Eloquent 模型。
 */
class AdminUser extends Model implements AuthenticatableContract
{
    use \Illuminate\Auth\Authenticatable;

    protected $table = 'admin_users';

    /**
     * 可批量赋值的属性。
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'phone',
        'password',
        'avatar',
        'status',
        'last_login_at',
        'last_login_ip',
    ];

    /**
     * 序列化时应隐藏的属性。
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * 获取应转换的属性。
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'status' => 'integer',
        ];
    }

    /**
     * 检查用户是否启用
     */
    public function isEnabled(): bool
    {
        return $this->status === 1;
    }
}
