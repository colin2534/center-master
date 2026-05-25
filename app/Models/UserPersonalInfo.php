<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserPersonalInfo extends Model
{
    use HasFactory;

    protected $table = 'user_personal_infos';

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'content',
    ];
}
