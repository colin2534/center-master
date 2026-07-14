<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentMaterialMetricSnapshot extends Model
{
    protected $fillable = ['content_material_id', 'metrics', 'captured_at'];

    protected function casts(): array
    {
        return ['metrics' => 'array', 'captured_at' => 'datetime'];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(ContentMaterial::class, 'content_material_id');
    }
}
