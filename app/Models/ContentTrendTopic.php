<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentTrendTopic extends Model
{
    protected $fillable = [
        'canonical_key',
        'title',
        'first_seen_at',
        'last_seen_at',
        'appearance_count',
        'platform_count',
        'best_rank',
        'cross_platform_score',
        'keyword_groups',
        'keywords',
    ];

    protected $casts = [
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'cross_platform_score' => 'decimal:2',
        'keyword_groups' => 'array',
        'keywords' => 'array',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(ContentTrendEntry::class);
    }
}
