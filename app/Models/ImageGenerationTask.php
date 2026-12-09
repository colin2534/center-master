<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImageGenerationTask extends Model
{
    protected $fillable = [
        'public_id',
        'user_id',
        'status',
        'model',
        'prompt_hash',
        'prompt',
        'reference_images',
        'images',
        'gateway_request_id',
        'billed_amount',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'images' => 'array',
            'reference_images' => 'array',
            'billed_amount' => 'decimal:4',
        ];
    }
}
