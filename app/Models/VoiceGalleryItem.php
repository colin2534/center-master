<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VoiceGalleryItem extends Model
{
    protected $fillable = [
        'name',
        'voice_id',
        'provider',
        'category',
        'description',
        'tags',
        'sample_url',
        'sort_order',
        'enabled',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'sort_order' => 'integer',
            'enabled' => 'boolean',
        ];
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(VoiceGalleryFavorite::class);
    }

    public function toAdminArray(): array
    {
        return $this->toArray() + [
            'favorite_count' => (int) ($this->favorites_count ?? 0),
        ];
    }

    public function toUserArray(bool $favorite = false): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'voice_id' => $this->voice_id,
            'provider' => $this->provider,
            'category' => $this->category,
            'description' => $this->description,
            'tags' => $this->tags ?: [],
            'sample_url' => $this->sample_url,
            'favorite' => $favorite,
        ];
    }
}
