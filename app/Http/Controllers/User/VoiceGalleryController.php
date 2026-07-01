<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\VoiceGalleryFavorite;
use App\Models\VoiceGalleryItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoiceGalleryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user('web')->id;
        $favoriteIds = VoiceGalleryFavorite::query()
            ->where('user_id', $userId)
            ->pluck('voice_gallery_item_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $items = VoiceGalleryItem::query()
            ->where('enabled', true)
            ->orderByRaw('CASE WHEN id IN ('.($favoriteIds ? implode(',', $favoriteIds) : '0').') THEN 0 ELSE 1 END')
            ->orderBy('sort_order')
            ->latest()
            ->get()
            ->map(fn (VoiceGalleryItem $item) => $item->toUserArray(in_array((int) $item->id, $favoriteIds, true)))
            ->values();

        return $this->Success([
            'voices' => $items,
        ]);
    }

    public function favorite(Request $request, int $id): JsonResponse
    {
        $item = VoiceGalleryItem::query()->where('enabled', true)->findOrFail($id);
        VoiceGalleryFavorite::query()->firstOrCreate([
            'user_id' => (int) $request->user('web')->id,
            'voice_gallery_item_id' => (int) $item->id,
        ]);

        return $this->Success([
            'id' => (int) $item->id,
            'favorite' => true,
        ]);
    }

    public function unfavorite(Request $request, int $id): JsonResponse
    {
        VoiceGalleryFavorite::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->where('voice_gallery_item_id', $id)
            ->delete();

        return $this->Success([
            'id' => $id,
            'favorite' => false,
        ]);
    }
}
