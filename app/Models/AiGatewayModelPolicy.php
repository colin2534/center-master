<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiGatewayModelPolicy extends Model
{
    protected $fillable = [
        'model',
        'provider',
        'upstream_model',
        'type',
        'enabled',
        'input_token_price',
        'output_token_price',
        'cached_input_token_price',
        'token_price_unit',
        'image_price',
        'request_price',
        'billing_multiplier',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'input_token_price' => 'decimal:6',
            'output_token_price' => 'decimal:6',
            'cached_input_token_price' => 'decimal:6',
            'token_price_unit' => 'integer',
            'image_price' => 'decimal:4',
            'request_price' => 'decimal:4',
            'billing_multiplier' => 'decimal:4',
        ];
    }
}
