<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopicRadarRunStep extends Model
{
    protected $fillable = [
        'topic_radar_run_id', 'step_key', 'status', 'input_count', 'output_count', 'error_count', 'cost',
        'error_message', 'metadata', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'input_count' => 'integer',
        'output_count' => 'integer',
        'error_count' => 'integer',
        'cost' => 'float',
        'metadata' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(TopicRadarRun::class, 'topic_radar_run_id');
    }
}
