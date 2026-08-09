<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopicRadarKeyword extends Model
{
    protected $fillable = [
        'user_id', 'topic_radar_rule_id', 'keyword', 'source', 'source_metadata', 'status', 'weight',
        'hit_count', 'first_hit_at', 'last_hit_at',
    ];

    protected $casts = [
        'source_metadata' => 'array',
        'weight' => 'float',
        'hit_count' => 'integer',
        'first_hit_at' => 'datetime',
        'last_hit_at' => 'datetime',
    ];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(TopicRadarRule::class, 'topic_radar_rule_id');
    }
}
