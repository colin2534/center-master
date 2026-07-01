<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VoiceGalleryItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoiceGalleryController extends AdminBaseController
{
    public function index(): JsonResponse
    {
        return $this->Success([
            'items' => VoiceGalleryItem::query()
                ->withCount('favorites')
                ->orderBy('sort_order')
                ->orderByDesc('enabled')
                ->latest()
                ->get()
                ->map(fn (VoiceGalleryItem $item) => $item->toAdminArray())
                ->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $item = VoiceGalleryItem::query()->create($this->validatedData($request));

        return Controller::JsonResponse(self::ResponseStatus_SUCCESS, '', [
            'item' => $item->fresh()->toAdminArray(),
            'items' => $this->items(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $item = VoiceGalleryItem::query()->findOrFail($id);
        $item->fill($this->validatedData($request, true))->save();

        return $this->Success([
            'item' => $item->fresh()->toAdminArray(),
            'items' => $this->items(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        VoiceGalleryItem::query()->findOrFail($id)->delete();

        return $this->Success([
            'items' => $this->items(),
        ]);
    }

    private function items()
    {
        return VoiceGalleryItem::query()
            ->withCount('favorites')
            ->orderBy('sort_order')
            ->orderByDesc('enabled')
            ->latest()
            ->get()
            ->map(fn (VoiceGalleryItem $item) => $item->toAdminArray())
            ->values();
    }

    private function validatedData(Request $request, bool $updating = false): array
    {
        $required = $updating ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:120'],
            'voice_id' => [$required, 'string', 'max:180'],
            'provider' => ['nullable', 'string', 'max:60'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:1000'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:40'],
            'sample_url' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'enabled' => ['nullable', 'boolean'],
        ]);
    }
}
