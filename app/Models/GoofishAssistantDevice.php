<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class GoofishAssistantDevice extends Model
{
    protected $fillable = ['user_id', 'device_identifier_hash', 'name', 'token_prefix', 'token_hash', 'last_used_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    public static function identifierHash(string $identifier): string
    {
        return hash('sha256', trim($identifier));
    }

    public static function issue(User $user, string $identifier, string $name): array
    {
        return self::issueForHash($user, self::identifierHash($identifier), $name);
    }

    public static function issueForHash(User $user, string $hash, string $name): array
    {
        $existing = self::query()->where('user_id', $user->id)->where('device_identifier_hash', $hash)->first();
        self::query()->where('user_id', $user->id)->active()
            ->when($existing, fn (Builder $query) => $query->whereKeyNot($existing->getKey()))
            ->update(['revoked_at' => now()]);

        $plain = 'gf_'.Str::random(64);
        $device = $existing ?: new self(['user_id' => $user->id, 'device_identifier_hash' => $hash]);
        $device->forceFill([
            'name' => mb_substr(trim($name) ?: '本地设备', 0, 100),
            'token_prefix' => substr($plain, 0, 12),
            'token_hash' => hash('sha256', $plain),
            'revoked_at' => null,
            'last_used_at' => now(),
        ])->save();

        return [$device, $plain];
    }

    public static function authenticate(string $plain): ?self
    {
        if (! str_starts_with($plain, 'gf_')) return null;

        return self::query()->active()->where('token_hash', hash('sha256', $plain))->first();
    }
}
