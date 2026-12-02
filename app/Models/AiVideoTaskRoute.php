<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiVideoTaskRoute extends Model
{
    protected $fillable = ['user_id', 'task_id', 'config'];
    protected $hidden = ['config'];
    protected $casts = ['config' => 'encrypted:array'];
}
