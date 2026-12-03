<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionTask extends Model
{
    protected $guarded = [];
    protected $hidden = ['audio_path'];
}
