<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class PlatformApiKey extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'name',
        'key_prefix',
        'key_hash',
        'status',
        'is_default',
        'plain_key_encrypted',
        'allowed_models',
        'daily_limit',
        'monthly_limit',
        'image_generation_limit',
        'last_used_at',
        'last_used_ip',
        'expires_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'allowed_models' => 'array',
            'is_default' => 'boolean',
            'plain_key_encrypted' => 'encrypted',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function generatePlainKey(): string
    {
        return 'sk-platform-'.Str::random(48);
    }

    public static function hashPlainKey(string $plainKey): string
    {
        return hash_hmac('sha256', $plainKey, (string) config('app.key'));
    }

    public static function prefixFor(string $plainKey): string
    {
        return substr($plainKey, 0, 18);
    }

    public function isActive(): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        return !$this->expires_at || $this->expires_at->isFuture();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
