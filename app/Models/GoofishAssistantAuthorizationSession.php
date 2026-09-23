<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class GoofishAssistantAuthorizationSession extends Model
{
    use HasUuids;

    protected $fillable = ['user_code', 'device_identifier_hash', 'device_name', 'user_id', 'status', 'device_token_encrypted', 'expires_at', 'approved_at', 'consumed_at'];

    protected $hidden = ['device_token_encrypted'];

    protected function casts(): array
    {
        return [
            'device_token_encrypted' => 'encrypted',
            'expires_at' => 'datetime',
            'approved_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public static function begin(string $deviceId, string $deviceName): self
    {
        do {
            $code = Str::upper(Str::random(8));
        } while (self::query()->where('user_code', $code)->exists());

        return self::query()->create([
            'user_code' => $code,
            'device_identifier_hash' => GoofishAssistantDevice::identifierHash($deviceId),
            'device_name' => mb_substr(trim($deviceName) ?: '本地设备', 0, 100),
            'status' => 'pending',
            'expires_at' => now()->addMinutes(10),
        ]);
    }
}
