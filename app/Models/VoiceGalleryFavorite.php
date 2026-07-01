<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoiceGalleryFavorite extends Model
{
    protected $fillable = [
        'user_id',
        'voice_gallery_item_id',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(VoiceGalleryItem::class, 'voice_gallery_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
