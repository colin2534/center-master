<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TopicRadarDiscovery extends Model
{
    protected $fillable = [
        'user_id', 'topic_radar_rule_id', 'content_material_id', 'source_platform', 'source_type',
        'external_id', 'identity_hash', 'content_type', 'title', 'summary', 'content', 'source_url',
        'author_name', 'author_external_id', 'metrics', 'raw_snapshot', 'status', 'published_at',
        'first_seen_at', 'last_seen_at',
    ];

    protected $casts = [
        'metrics' => 'array',
        'raw_snapshot' => 'array',
        'published_at' => 'datetime',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(TopicRadarRule::class, 'topic_radar_rule_id');
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(TopicRadarTopic::class, 'topic_radar_discovery_topic')
            ->withPivot(['relevance_score', 'evidence_role'])
            ->withTimestamps();
    }
}
