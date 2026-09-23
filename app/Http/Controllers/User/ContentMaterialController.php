<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\ContentMaterial;
use App\Models\ContentMaterialFolder;
use App\Models\ContentMaterialMetricSnapshot;
use App\Services\ContentMaterials\ContentMaterialMediaCacheService;
use App\Support\BackgroundArtisan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class ContentMaterialController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user('web')->id;
        $query = ContentMaterial::query()->with('folder:id,name,color')->where('user_id', $userId);

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        if ($platform = $request->string('platform')->trim()->value()) {
            $query->where('source_platform', $platform);
        }

        if ($type = $request->string('content_type')->trim()->value()) {
            $query->where('content_type', $type);
        }

        if ($sourceMethod = $request->string('source_method')->trim()->value()) {
            $query->where('source_method', $sourceMethod);
        }

        if ($sourceId = $request->integer('content_source_id')) {
            $query->where('content_source_id', $sourceId);
        }

        if ($request->has('folder_id')) {
            $folderId = $request->input('folder_id');
            $folderId === 'unfiled' ? $query->whereNull('folder_id') : $query->where('folder_id', $folderId);
        }

        if ($keyword = $request->string('q')->trim()->value()) {
            $query->where(function ($builder) use ($keyword) {
                $builder->where('title', 'like', "%{$keyword}%")
                    ->orWhere('author_name', 'like', "%{$keyword}%")
                    ->orWhere('original_text', 'like', "%{$keyword}%")
                    ->orWhere('transcript', 'like', "%{$keyword}%");
            });
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $materials = $query->latest('reviewed_at')->latest()->paginate($perPage);

        return $this->Success([
            'items' => $materials->getCollection()->map(fn (ContentMaterial $item) => $item->toMaterialArray())->values(),
            'pagination' => [
                'current_page' => $materials->currentPage(),
                'per_page' => $materials->perPage(),
                'total' => $materials->total(),
                'last_page' => $materials->lastPage(),
            ],
            'summary' => [
                'inbox' => ContentMaterial::query()->where('user_id', $userId)->where('status', 'inbox')->count(),
                'library' => ContentMaterial::query()->where('user_id', $userId)->where('status', 'library')->count(),
                'archived' => ContentMaterial::query()->where('user_id', $userId)->where('status', 'archived')->count(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatedPayload($request, true);
        $data['user_id'] = (int) $request->user('web')->id;
        $this->ensureOwnedFolder($data['user_id'], $data['folder_id'] ?? null);
        $data['first_collected_at'] = now();

        $material = ContentMaterial::query()->create($data);
        $this->captureMetrics($material, $data);

        return $this->Success($material->fresh()->toMaterialArray(true), '素材已收录，等待审核入库。');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->Success($this->ownedMaterial($request, $id)->load('folder:id,name,color')->toMaterialArray(true));
    }

    public function preview(Request $request, int $id)
    {
        $material = $this->ownedMaterial($request, $id);
        $cache = app(ContentMaterialMediaCacheService::class);
        abort_unless($cache->isCached($material), 404, '视频尚未缓存完成。');

        return response()->file($cache->path($material), [
            'Content-Type' => 'video/mp4',
            'Cache-Control' => 'private, max-age=604800, immutable',
            'Content-Disposition' => 'inline; filename="material-'.$material->id.'.mp4"',
        ]);
    }

    public function download(Request $request, int $id)
    {
        $material = $this->ownedMaterial($request, $id);
        $cache = app(ContentMaterialMediaCacheService::class);
        abort_unless($cache->isCached($material), 404, '视频尚未缓存完成。');

        return response()->download(
            $cache->path($material),
            'material-'.$material->id.'.mp4',
            ['Content-Type' => 'video/mp4']
        );
    }

    public function downloadAudio(Request $request, int $id)
    {
        $material = $this->ownedMaterial($request, $id);
        $cache = app(ContentMaterialMediaCacheService::class);
        $cache->cacheAudio($material);

        return response()->download(
            $cache->audioPath($material),
            'material-'.$material->id.'-audio.mp3',
            ['Content-Type' => 'audio/mpeg']
        );
    }

    public function previewStatus(Request $request, int $id): JsonResponse
    {
        $material = $this->ownedMaterial($request, $id);
        $status = app(ContentMaterialMediaCacheService::class)->status($material);

        return $this->Success($status + [
            'preview_url' => $status['status'] === 'ready' ? "/user/content-materials/{$material->id}/preview" : null,
        ]);
    }

    public function preparePreview(Request $request, int $id): JsonResponse
    {
        $material = $this->ownedMaterial($request, $id);
        $cache = app(ContentMaterialMediaCacheService::class);
        $status = $cache->status($material);

        if (in_array($status['status'], ['ready', 'processing'], true)) {
            return $this->Success($status);
        }

        try {
            $cache->markProcessing($material);
        } catch (\Throwable $exception) {
            return $this->Success(['status' => 'failed', 'message' => $exception->getMessage()]);
        }

        app(BackgroundArtisan::class)->run('content-materials:prepare-media', [(string) $material->id, (string) $material->user_id]);

        return $this->Success(['status' => 'processing', 'message' => '视频正在缓存，请稍后预览。']);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $material = $this->ownedMaterial($request, $id);
        $data = $this->validatedPayload($request);
        $this->ensureOwnedFolder((int) $request->user('web')->id, $data['folder_id'] ?? null);
        $material->fill($data);
        $material->save();
        $this->captureMetrics($material, $data);

        return $this->Success($material->fresh()->load('folder:id,name,color')->toMaterialArray(true), '素材已更新。');
    }

    public function review(Request $request, int $id): JsonResponse
    {
        $material = $this->ownedMaterial($request, $id);
        $data = $request->validate([
            'status' => 'required|in:inbox,library,archived',
            'folder_id' => 'nullable|integer',
        ]);
        $status = $data['status'];
        $folderId = array_key_exists('folder_id', $data) ? $data['folder_id'] : $material->folder_id;
        $this->ensureOwnedFolder((int) $request->user('web')->id, $folderId);

        $material->forceFill([
            'status' => $status,
            'folder_id' => $folderId,
            'reviewed_at' => $status === 'library' ? now() : $material->reviewed_at,
        ])->save();

        return $this->Success(
            $material->fresh()->load('folder:id,name,color')->toMaterialArray(true),
            $status === 'library' ? '素材已审核入库。' : '素材状态已更新。'
        );
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->ownedMaterial($request, $id)->delete();

        return $this->Success(['id' => $id], '素材已删除。');
    }

    private function ownedMaterial(Request $request, int $id): ContentMaterial
    {
        return ContentMaterial::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->findOrFail($id);
    }

    private function validatedPayload(Request $request, bool $creating = false): array
    {
        $rules = [
            'source_platform' => [$creating ? 'required' : 'sometimes', 'in:manual,xiaohongshu,douyin,tiktok,bilibili,kuaishou,wechat'],
            'source_method' => ['sometimes', 'in:manual,benchmark_account,keyword,hot_list,recommended,link,plugin'],
            'source_url' => ['nullable', 'url', 'max:1000'],
            'content_type' => ['sometimes', 'in:video,image_text,text,live_clip'],
            'title' => [$creating ? 'required' : 'sometimes', 'nullable', 'string', 'max:500'],
            'original_text' => ['nullable', 'string', 'max:60000'],
            'transcript' => ['nullable', 'string', 'max:60000'],
            'cleaned_text' => ['nullable', 'string', 'max:60000'],
            'author_name' => ['nullable', 'string', 'max:160'],
            'author_url' => ['nullable', 'url', 'max:1000'],
            'cover_url' => ['nullable', 'url', 'max:1000'],
            'media_url' => ['nullable', 'url', 'max:1000'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:50'],
            'hashtags' => ['nullable', 'array', 'max:30'],
            'hashtags.*' => ['string', 'max:80'],
            'metrics' => ['nullable', 'array'],
            'metrics.likes' => ['nullable', 'integer', 'min:0'],
            'metrics.collects' => ['nullable', 'integer', 'min:0'],
            'metrics.comments' => ['nullable', 'integer', 'min:0'],
            'metrics.shares' => ['nullable', 'integer', 'min:0'],
            'metrics.plays' => ['nullable', 'integer', 'min:0'],
            'published_at' => ['nullable', 'date'],
            'folder_id' => ['nullable', 'integer'],
        ];

        $data = $request->validate($rules);
        $data['source_method'] = $data['source_method'] ?? 'manual';
        $data['content_type'] = $data['content_type'] ?? 'video';

        if (array_key_exists('metrics', $data)) {
            $data['metrics'] = array_filter(
                Arr::only($data['metrics'] ?? [], ['likes', 'collects', 'comments', 'shares', 'plays']),
                fn ($value) => $value !== null
            );
        }

        return $data;
    }

    private function ensureOwnedFolder(int $userId, mixed $folderId): void
    {
        if ($folderId === null || $folderId === '') {
            return;
        }

        ContentMaterialFolder::query()->where('user_id', $userId)->findOrFail((int) $folderId);
    }

    private function captureMetrics(ContentMaterial $material, array $data): void
    {
        if (!array_key_exists('metrics', $data) || $data['metrics'] === []) {
            return;
        }

        ContentMaterialMetricSnapshot::query()->create([
            'content_material_id' => $material->id,
            'metrics' => $data['metrics'],
            'captured_at' => now(),
        ]);
    }
}
