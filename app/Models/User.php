<?php

namespace App\Models;

use App\Exceptions\RunException;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;

class User extends Model implements AuthenticatableContract
{
    use Authenticatable;

    private const REFERRAL_CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (! $user->referral_code) {
                $user->referral_code = self::generateReferralCode();
            }
        });
        static::created(fn (User $user) => app(\App\Services\Workflow\DefaultProductAssets::class)->ensureFor((int) $user->id));
    }

    public static function generateReferralCode(): string
    {
        do {
            $code = '';
            $lastIndex = strlen(self::REFERRAL_CODE_ALPHABET) - 1;

            for ($index = 0; $index < 8; $index++) {
                $code .= self::REFERRAL_CODE_ALPHABET[random_int(0, $lastIndex)];
            }
        } while (self::query()->where('referral_code', $code)->exists());

        return $code;
    }

    protected $fillable = [
        'name',
        'phone',
        'email',
        'password',
        'group_id',
        'nick_name',
        'referrer_user_id',
        'referral_reward_total',
        'referral_code',
        'testcard_logo_file_id',
        'testcard_info_form',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
        'testcard_info_form' => 'json',
        'referral_reward_total' => 'decimal:2',
    ];

    /**
     * 关联钱包
     */
    public function wallet(): \Illuminate\Database\Eloquent\Relations\HasOne|User
    {
        return $this->hasOne(UserWallet::class, 'id');
    }

    /**
     * 关联交易流水
     */
    public function transactions(): User|\Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(UserTransaction::class, 'user_id');
    }

    public function referrer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_user_id');
    }

    public function referrals(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(User::class, 'referrer_user_id');
    }

    /**
     * 关联用户组
     */
    public function group(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(UserGroup::class, 'group_id');
    }

    /**
     * 创建新用户
     * @param string $phone
     * @param string $password
     * @param string $nick_name
     * @return User
     * @throws RunException
     */
    public static function RegisterNewUser(string $phone, string $nick_name=''): User
    {
        $check = User::where('phone', $phone)->first();
        if ($check) throw new RunException('该手机号已被注册');

        // 创建用户
        $user = new self();
        $user->phone = $phone;
        $user->nick_name = $nick_name;
        $user->save();

        // 创建钱包
        $user->wallet()->save(new UserWallet());

        return $user;
    }
}
