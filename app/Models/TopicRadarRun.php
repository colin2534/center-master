<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TopicRadarRun extends Model
{
    protected $fillable = [
        'user_id', 'topic_radar_rule_id', 'trigger', 'status', 'scanned_count', 'selected_count',
        'scoring_version', 'config_snapshot', 'error_message', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return ['config_snapshot' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(TopicRadarRunStep::class);
    }
}
