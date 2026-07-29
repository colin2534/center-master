<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentTrendSnapshot extends Model
{
    protected $fillable = [
        'provider',
        'source_key',
        'platform',
        'list_type',
        'source_title',
        'group_key',
        'status',
        'item_count',
        'upstream_updated_at',
        'captured_at',
        'error_message',
    ];

    protected $casts = [
        'upstream_updated_at' => 'datetime',
        'captured_at' => 'datetime',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(ContentTrendEntry::class);
    }
}
