<?php

namespace App\Services\Workflow;

use App\Models\User;
use App\Models\UserPersonalInfo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DefaultProductAssets
{
    public function ensureFor(int $userId): void
    {
        if (!config('app.internal_brand')) return;
        $disk = Storage::disk('local');
        $path = 'defaults/nuodun-product-assets.json';
        if (!$disk->exists($path)) return;
        $defaults = json_decode($disk->get($path), true);
        if (!is_array($defaults) || !filled($defaults['panorama'] ?? null) || !filled($defaults['motif'] ?? null)) return;

        DB::transaction(function () use ($userId, $defaults) {
            if (!User::query()->whereKey($userId)->lockForUpdate()->first(['id'])) return;
            if (UserPersonalInfo::query()->where('user_id', $userId)->whereIn('type', ['全景信息', '核心母题'])->exists()) return;
            UserPersonalInfo::create(['user_id' => $userId, 'type' => '全景信息', 'title' => '企业/品牌全景', 'content' => $defaults['panorama']]);
            UserPersonalInfo::create(['user_id' => $userId, 'type' => '核心母题', 'title' => '选定核心母题', 'content' => $defaults['motif']]);
        });
    }
}
