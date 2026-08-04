<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CopywritingDocument extends Model
{
    protected $fillable = [
        'user_id', 'product_id', 'knowledge_asset_ids', 'title', 'content', 'source_content_snapshot',
        'platform', 'category', 'target_length', 'generation_mode', 'model', 'generation_instruction',
        'status', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'knowledge_asset_ids' => 'array',
            'source_content_snapshot' => 'array',
            'metadata' => 'array',
            'target_length' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(ContentMaterial::class, 'copywriting_document_materials')
            ->withPivot('position')
            ->orderByPivot('position');
    }
}
