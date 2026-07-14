<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentSource extends Model
{
    protected $fillable = [
        'user_id', 'folder_id', 'platform', 'source_type', 'name', 'external_id', 'source_url', 'avatar_url', 'config', 'profile_data',
        'enabled', 'sync_frequency', 'last_synced_at', 'last_sync_status', 'last_sync_count', 'last_error',
    ];

    protected function casts(): array
    {
        return [
            'config' => 'array', 'profile_data' => 'array', 'enabled' => 'boolean', 'last_synced_at' => 'datetime',
            'last_sync_count' => 'integer',
        ];
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ContentMaterial::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ContentMaterialFolder::class, 'folder_id');
    }
}
