<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreativeCanvas extends Model
{
    protected $fillable = ['user_id', 'title', 'graph', 'revision'];
    protected $casts = ['graph' => 'array', 'revision' => 'integer'];
}
