<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopicRadarCandidate extends Model
{
    protected $fillable = [
        'user_id', 'topic_radar_rule_id', 'content_material_id', 'content_trend_topic_id',
        'candidate_key', 'source_type', 'source_platform', 'title', 'summary', 'source_url',
        'author_name', 'total_score', 'relative_ratio', 'growth_rate', 'tier', 'scoring_version', 'scores', 'evidence',
        'recommendation_reason', 'adaptation_direction', 'recommended_formats', 'status',
        'feedback_note', 'first_seen_at', 'last_seen_at', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'total_score' => 'float',
            'relative_ratio' => 'float',
            'growth_rate' => 'float',
            'scores' => 'array',
            'evidence' => 'array',
            'recommended_formats' => 'array',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(TopicRadarRule::class, 'topic_radar_rule_id');
    }
}
