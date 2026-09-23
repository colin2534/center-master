<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VideoUpscaleTask extends Model
{
    protected $fillable = [
        'public_id', 'user_id', 'source_url', 'target_resolution', 'status', 'output_url', 'error_message',
        'started_at', 'completed_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];
}
