<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocialAccount extends Model
{
    protected $fillable = [
        'user_id', 'platform', 'account_name', 'display_name', 'phone_alias',
        'homepage_url', 'positioning', 'login_status', 'last_checked_at',
        'last_published_at', 'notes', 'enabled',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'last_checked_at' => 'datetime',
        'last_published_at' => 'datetime',
    ];
}
