<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TopicRadarRule extends Model
{
    protected $fillable = [
        'user_id', 'name', 'keywords', 'excluded_keywords', 'platforms', 'recommended_formats',
        'minimum_interactions', 'lookback_days', 'enabled', 'version', 'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'excluded_keywords' => 'array',
            'platforms' => 'array',
            'recommended_formats' => 'array',
            'minimum_interactions' => 'integer',
            'lookback_days' => 'integer',
            'enabled' => 'boolean',
            'version' => 'integer',
            'last_run_at' => 'datetime',
        ];
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(TopicRadarCandidate::class);
    }

    public function keywords(): HasMany
    {
        return $this->hasMany(TopicRadarKeyword::class);
    }

    public function topics(): HasMany
    {
        return $this->hasMany(TopicRadarTopic::class);
    }
}
