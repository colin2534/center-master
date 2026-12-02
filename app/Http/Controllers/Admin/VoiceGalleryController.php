<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiApiIntegration;
use App\Models\VoiceGalleryItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
        $this->generateSampleIfNeeded($item);

        return Controller::JsonResponse(self::ResponseStatus_SUCCESS, '', [
            'item' => $item->fresh()->toAdminArray(),
            'items' => $this->items(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $item = VoiceGalleryItem::query()->findOrFail($id);
        $item->fill($this->validatedData($request, true))->save();
        $this->generateSampleIfNeeded($item);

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

    public function generateMissingSamples(): JsonResponse
    {
        $attempted = 0;
        $generated = 0;

        VoiceGalleryItem::query()
            ->where(function ($query) {
                $query->whereNull('sample_url')->orWhere('sample_url', '');
            })
            ->orderBy('id')
            ->chunkById(20, function ($items) use (&$attempted, &$generated) {
                foreach ($items as $item) {
                    $attempted++;
                    if ($this->generateSampleIfNeeded($item)) {
                        $generated++;
                    }
                }
            });

        return $this->Success([
            'attempted' => $attempted,
            'generated' => $generated,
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

    public function generateSampleIfNeeded(VoiceGalleryItem $item): bool
    {
        if (filled($item->sample_url)) {
            return false;
        }

        $integration = AiApiIntegration::defaultFor(AiApiIntegration::CATEGORY_AUDIO);
        if (!$integration) return false;
        $baseUrl = trim((string) ($integration?->base_url ?: config('voice_clone.base_url')));
        $apiKey = trim((string) ($integration?->api_key ?: config('voice_clone.api_key')));
        if ($baseUrl === '' || $apiKey === '') {
            return false;
        }

        try {
            $request = Http::connectTimeout((int) config('voice_clone.connect_timeout', 60))
                ->timeout((int) config('voice_clone.timeout', 300))
                ->withToken($apiKey)
                ->withHeaders(['Content-Type' => 'application/json', 'model' => (string) ($integration?->model ?: config('voice_clone.tts_model', 's2-pro'))]);
            $proxy = trim((string) config('voice_clone.proxy', ''));
            if ($proxy !== '') {
                $request = $request->withOptions(['proxy' => $proxy]);
            }

            $response = $request->post(rtrim($baseUrl, '/').'/'.ltrim((string) config('voice_clone.tts_path', '/v1/tts'), '/'), [
                'text' => '你好，很高兴在声音广场和你相遇。',
                'reference_id' => $item->voice_id,
                'format' => 'mp3',
                'sample_rate' => 44100,
                'mp3_bitrate' => 128,
                'prosody' => ['speed' => 1, 'volume' => 0, 'normalize_loudness' => true],
            ]);
            if (!$response->successful() || str_contains((string) $response->header('Content-Type', ''), 'application/json') || $response->body() === '') {
                return false;
            }

            $path = 'voice-gallery/'.Carbon::now()->format('Ymd').'/'.Str::lower(Str::random(12)).'.mp3';
            Storage::disk('audio')->put($path, $response->body());
            $item->forceFill(['sample_url' => url('/uploads/audios/'.$path)])->save();
            return true;
        } catch (\Throwable) {
            // A gallery item is still valid without a sample. The admin can save it and retry later.
            return false;
        }
    }
}
