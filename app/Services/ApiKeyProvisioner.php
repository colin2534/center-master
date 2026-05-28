<?php

namespace App\Services;

use App\Models\AiGatewayUserLimit;
use App\Models\PlatformApiKey;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ApiKeyProvisioner
{
    public function ensureDefaultForUser(User $user): PlatformApiKey
    {
        return DB::transaction(function () use ($user) {
            AiGatewayUserLimit::ensureForUser((int) $user->id);

            $defaultKey = PlatformApiKey::where('user_id', $user->id)
                ->where('is_default', true)
                ->first();

            if ($defaultKey) {
                return $defaultKey;
            }

            [$key] = $this->createForUser($user, '默认 API Key', [], true);

            return $key;
        });
    }

    public function createForUser(User $user, string $name, array $limits = [], bool $makeDefault = false): array
    {
        return DB::transaction(function () use ($user, $name, $limits, $makeDefault) {
            AiGatewayUserLimit::ensureForUser((int) $user->id);

            $hasDefault = PlatformApiKey::where('user_id', $user->id)
                ->where('is_default', true)
                ->exists();
            $makeDefault = $makeDefault || ! $hasDefault;

            if ($makeDefault) {
                PlatformApiKey::where('user_id', $user->id)->update(['is_default' => false]);
            }

            $plainKey = PlatformApiKey::generatePlainKey();
            $apiKey = PlatformApiKey::create([
                'user_id' => $user->id,
                'name' => $name ?: 'API Key',
                'key_prefix' => PlatformApiKey::prefixFor($plainKey),
                'key_hash' => PlatformApiKey::hashPlainKey($plainKey),
                'plain_key_encrypted' => $plainKey,
                'status' => 'active',
                'is_default' => $makeDefault,
                'daily_limit' => $limits['daily_limit'] ?? null,
                'monthly_limit' => $limits['monthly_limit'] ?? null,
                'image_generation_limit' => $limits['image_generation_limit'] ?? null,
            ]);

            return [$apiKey, $plainKey];
        });
    }

    public function rotateKey(PlatformApiKey $key): array
    {
        $plainKey = PlatformApiKey::generatePlainKey();
        $key->forceFill([
            'key_prefix' => PlatformApiKey::prefixFor($plainKey),
            'key_hash' => PlatformApiKey::hashPlainKey($plainKey),
            'plain_key_encrypted' => $plainKey,
            'status' => 'active',
            'revoked_at' => null,
        ])->save();

        return [$key->fresh(), $plainKey];
    }

    public function setDefault(PlatformApiKey $key): PlatformApiKey
    {
        return DB::transaction(function () use ($key) {
            PlatformApiKey::where('user_id', $key->user_id)->update(['is_default' => false]);
            $key->forceFill([
                'is_default' => true,
                'status' => 'active',
                'revoked_at' => null,
            ])->save();

            return $key->fresh();
        });
    }
}
