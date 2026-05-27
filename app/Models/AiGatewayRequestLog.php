<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiGatewayRequestLog extends Model
{
    protected $fillable = [
        'request_id',
        'user_id',
        'api_key_id',
        'endpoint',
        'method',
        'request_type',
        'model',
        'upstream_model',
        'status',
        'http_status',
        'upstream_status',
        'prompt_tokens',
        'completion_tokens',
        'cached_tokens',
        'total_tokens',
        'estimated_cost',
        'actual_cost',
        'billed_amount',
        'error_code',
        'error_message',
        'latency_ms',
        'ip',
        'user_agent',
        'request_body_hash',
        'response_body_hash',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(PlatformApiKey::class, 'api_key_id');
    }
}
