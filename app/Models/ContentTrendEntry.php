<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentTrendEntry extends Model
{
    protected $fillable = [
        'content_trend_snapshot_id',
        'content_trend_topic_id',
        'platform',
        'list_type',
        'external_id',
        'title',
        'summary',
        'url',
        'rank',
        'previous_rank',
        'rank_delta',
        'heat_value',
        'heat_label',
        'keyword_groups',
        'keywords',
        'captured_at',
    ];

    protected $casts = [
        'heat_value' => 'decimal:2',
        'keyword_groups' => 'array',
        'keywords' => 'array',
        'captured_at' => 'datetime',
    ];

    public function topic(): BelongsTo
    {
        return $this->belongsTo(ContentTrendTopic::class, 'content_trend_topic_id');
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(ContentTrendSnapshot::class, 'content_trend_snapshot_id');
    }
}
