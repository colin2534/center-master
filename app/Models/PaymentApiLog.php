<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentApiLog extends Model
{
    protected $fillable = [
        'provider',
        'order_id',
        'out_trade_no',
        'endpoint',
        'method',
        'request_payload',
        'response_payload',
        'http_status',
        'result_code',
        'biz_result_code',
        'success',
        'duration_ms',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'response_payload' => 'array',
            'success' => 'boolean',
        ];
    }
}
