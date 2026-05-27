<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiGatewayMonthlyCounter extends Model
{
    protected $fillable = [
        'user_id',
        'api_key_id',
        'month',
        'request_count',
        'chat_request_count',
        'image_request_count',
        'estimated_cost',
        'actual_cost',
        'billed_amount',
    ];
}
