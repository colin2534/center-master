<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TopicRadarTopic extends Model
{
    protected $fillable = [
        'user_id', 'topic_radar_rule_id', 'canonical_key', 'title', 'summary', 'audience', 'pain_points',
        'keywords', 'scores', 'total_score', 'discovery_count', 'evidence_count', 'source_count', 'status',
        'first_seen_at', 'last_seen_at', 'reviewed_at',
    ];

    protected $casts = [
        'audience' => 'array',
        'pain_points' => 'array',
        'keywords' => 'array',
        'scores' => 'array',
        'total_score' => 'float',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (TopicRadarTopic $topic): void {
            $topic->canonical_rule_scope = (int) ($topic->topic_radar_rule_id ?? 0);
        });
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(TopicRadarRule::class, 'topic_radar_rule_id');
    }

    public function discoveries(): BelongsToMany
    {
        return $this->belongsToMany(TopicRadarDiscovery::class, 'topic_radar_discovery_topic')
            ->withPivot(['relevance_score', 'evidence_role'])
            ->withTimestamps();
    }
}
