<?php

namespace App\Http\Controllers\User;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\ContentMaterial;
use App\Models\ContentMaterialFolder;
use App\Models\ContentSource;
use App\Services\ContentMaterials\ContentMaterialBillingService;
use App\Services\ContentMaterials\ContentMaterialMediaCacheService;
use App\Services\ContentSources\TikHubContentSourceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\Process\Process;

class ContentSourceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $sources = ContentSource::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->where('source_type', 'account')
            ->when($request->string('platform')->trim()->value(), fn ($query, $platform) => $query->where('platform', $platform))
            ->with(['folder:id,name,color'])
            ->withCount('materials')
            ->latest()
            ->get()
            ->map(fn (ContentSource $source) => $this->sourceArray($source));

        return $this->Success(['items' => $sources]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => 'required|in:xiaohongshu,douyin',
            'name' => 'nullable|string|max:160',
            'source_url' => 'nullable|string|max:1000',
            'external_id' => 'nullable|string|max:300',
            'category' => 'nullable|string|max:80',
            'folder_id' => 'nullable|integer',
            'sync_frequency' => 'required|in:manual,daily,weekly',
            'initial_limit' => 'nullable|integer|min:1|max:20',
        ]);

        if (!($data['source_url'] ?? null) && !($data['external_id'] ?? null)) {
            return $this->Error('请填写账号主页链接或账号标识。');
        }

        $userId = (int) $request->user('web')->id;
        if (!empty($data['folder_id'])) {
            ContentMaterialFolder::query()->where('user_id', $userId)->findOrFail((int) $data['folder_id']);
        }

        if (!config('services.tikhub.api_key')) {
            return $this->Error('素材同步服务暂未配置，请联系开发者完成配置后再试。');
        }

        try {
            app(ContentMaterialBillingService::class)->ensureBalance($userId, ContentMaterialBillingService::ACCOUNT_ADD_FEE);
        } catch (RunException $exception) {
            return $this->Error($exception->getMessage());
        }

        $source = ContentSource::query()->create([
            'user_id' => $userId,
            'platform' => $data['platform'],
            'source_type' => 'account',
            'name' => ($data['name'] ?? null) ?: '待识别账号',
            'external_id' => ($data['external_id'] ?? null) ?: null,
            'source_url' => ($data['source_url'] ?? null) ?: null,
            'config' => ['category' => ($data['category'] ?? null) ?: null],
            'folder_id' => $data['folder_id'] ?? null,
            'enabled' => true,
            'sync_frequency' => $data['sync_frequency'],
        ]);
        app(ContentMaterialBillingService::class)->chargeAccountAdd($userId, (int) $source->id);

        try {
            $limit = (int) ($data['initial_limit'] ?? 12);
            $this->ensureSyncAndTranscriptionBalance($userId, $limit);
            $result = app(TikHubContentSourceService::class)->sync($source, $limit);
            $syncFee = app(ContentMaterialBillingService::class)->chargeMaterialSync($userId, (int) $result['count'], (int) $source->id);
            $autoPreviewCacheCount = $this->scheduleAutoPreviewCaches($result['auto_preview_material_ids'] ?? []);
            $autoTranscriptionCount = $this->scheduleAutoTranscriptions($userId, $result['auto_transcription_material_ids'] ?? []);
        } catch (RunException|RuntimeException $exception) {
            return $this->Success([
                'item' => $this->sourceArray($source->fresh()),
                'sync' => ['success' => false, 'message' => $exception->getMessage()],
            ], '账号已保存，首次同步未完成。');
        }

        return $this->Success([
            'item' => $this->sourceArray($result['source']),
            'sync' => [
                'success' => true,
                'count' => $result['count'],
                'fee' => $syncFee,
                'auto_preview_cache_count' => $autoPreviewCacheCount,
                'auto_transcription_count' => $autoTranscriptionCount,
            ],
        ], '账号已添加并完成首次同步。');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $source = $this->ownedSource($request, $id);
        $data = $request->validate([
            'name' => 'sometimes|string|max:160',
            'source_url' => 'sometimes|nullable|string|max:1000',
            'external_id' => 'sometimes|nullable|string|max:300',
            'category' => 'nullable|string|max:80',
            'enabled' => 'sometimes|boolean',
            'sync_frequency' => 'sometimes|in:manual,daily,weekly',
            'folder_id' => 'nullable|integer',
        ]);

        $config = $source->config ?: [];
        if (array_key_exists('category', $data)) {
            $config['category'] = $data['category'];
        }
        if (array_key_exists('folder_id', $data) && $data['folder_id']) {
            ContentMaterialFolder::query()
                ->where('user_id', (int) $request->user('web')->id)
                ->findOrFail((int) $data['folder_id']);
        }

        $source->fill([
            'name' => $data['name'] ?? $source->name,
            'source_url' => array_key_exists('source_url', $data) ? $data['source_url'] : $source->source_url,
            'external_id' => array_key_exists('external_id', $data) ? $data['external_id'] : $source->external_id,
            'enabled' => $data['enabled'] ?? $source->enabled,
            'sync_frequency' => $data['sync_frequency'] ?? $source->sync_frequency,
            'config' => $config,
            'folder_id' => array_key_exists('folder_id', $data) ? $data['folder_id'] : $source->folder_id,
        ])->save();

        return $this->Success($this->sourceArray($source->fresh()), '对标账号已更新。');
    }

    public function sync(Request $request, int $id): JsonResponse
    {
        $source = $this->ownedSource($request, $id);
        $data = $request->validate(['limit' => 'nullable|integer|min:1|max:20']);
        $userId = (int) $request->user('web')->id;
        $limit = (int) ($data['limit'] ?? 12);

        try {
            $this->ensureSyncAndTranscriptionBalance($userId, $limit);
            $result = app(TikHubContentSourceService::class)->sync($source, $limit);
            $syncFee = app(ContentMaterialBillingService::class)->chargeMaterialSync($userId, (int) $result['count'], (int) $source->id);
            $autoPreviewCacheCount = $this->scheduleAutoPreviewCaches($result['auto_preview_material_ids'] ?? []);
            $autoTranscriptionCount = $this->scheduleAutoTranscriptions($userId, $result['auto_transcription_material_ids'] ?? []);
        } catch (RunException|RuntimeException $exception) {
            return $this->Error($exception->getMessage());
        }

        return $this->Success([
            'item' => $this->sourceArray($result['source']),
            'count' => $result['count'],
            'fee' => $syncFee,
            'auto_preview_cache_count' => $autoPreviewCacheCount,
            'auto_transcription_count' => $autoTranscriptionCount,
        ], "已同步 {$result['count']} 条作品。");
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $source = $this->ownedSource($request, $id);
        $source->materials()->where('status', 'inbox')->delete();
        $source->delete();

        return $this->Success(['id' => $id], '对标账号已删除，已入库素材已保留。');
    }

    private function ensureSyncAndTranscriptionBalance(int $userId, int $limit): void
    {
        app(ContentMaterialBillingService::class)->ensureBalance(
            $userId,
            $limit * (ContentMaterialBillingService::MATERIAL_SYNC_FEE + ContentMaterialBillingService::TRANSCRIPTION_FEE)
        );
    }

    private function scheduleAutoTranscriptions(int $userId, array $materialIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $materialIds))));
        if (!$ids) {
            return 0;
        }

        $materials = ContentMaterial::query()
            ->where('user_id', $userId)
            ->whereIn('id', $ids)
            ->where('content_type', 'video')
            ->whereNotNull('media_url')
            ->get();

        $count = 0;
        foreach ($materials as $material) {
            if (
                filled($material->transcript)
                || in_array($material->transcription_status, ['pending', 'processing', 'completed'], true)
            ) {
                continue;
            }

            $material->forceFill(['transcription_status' => 'pending', 'transcription_error' => null])->save();
            $this->runArtisanInBackground('content-materials:transcribe', [(string) $material->id, (string) $userId]);
            $count++;
        }

        return $count;
    }

    private function scheduleAutoPreviewCaches(array $materialIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $materialIds))));
        if (!$ids) {
            return 0;
        }

        $cache = app(ContentMaterialMediaCacheService::class);
        $materials = ContentMaterial::query()
            ->whereIn('id', $ids)
            ->where('content_type', 'video')
            ->whereNotNull('media_url')
            ->get();

        $count = 0;
        foreach ($materials as $material) {
            $status = $cache->status($material);
            if (in_array($status['status'], ['ready', 'processing'], true)) {
                continue;
            }

            try {
                $cache->markProcessing($material);
                $this->runArtisanInBackground('content-materials:cache-preview', [(string) $material->id]);
                $count++;
            } catch (\Throwable) {
                // Caching is only a preview acceleration task; do not block account sync.
            }
        }

        return $count;
    }

    private function runArtisanInBackground(string $command, array $arguments): void
    {
        $parts = array_map('escapeshellarg', array_merge([PHP_BINARY, base_path('artisan'), $command], $arguments));

        if (DIRECTORY_SEPARATOR === '\\') {
            pclose(popen('start /B "" '.implode(' ', $parts).' > NUL 2>&1', 'r'));
            return;
        }

        Process::fromShellCommandline('nohup '.implode(' ', $parts).' > /dev/null 2>&1 &')->run();
    }

    private function ownedSource(Request $request, int $id): ContentSource
    {
        return ContentSource::query()->where('user_id', (int) $request->user('web')->id)->findOrFail($id);
    }

    private function sourceArray(ContentSource $source): array
    {
        return [
            'id' => $source->id,
            'platform' => $source->platform,
            'name' => $source->name,
            'external_id' => $source->external_id,
            'source_url' => $source->source_url,
            'avatar_url' => $source->avatar_url,
            'category' => $source->config['category'] ?? null,
            'folder_id' => $source->folder_id,
            'folder' => $source->folder ? ['id' => $source->folder->id, 'name' => $source->folder->name, 'color' => $source->folder->color] : null,
            'enabled' => $source->enabled,
            'sync_frequency' => $source->sync_frequency,
            'last_synced_at' => $source->last_synced_at?->toDateTimeString(),
            'last_sync_status' => $source->last_sync_status,
            'last_sync_count' => $source->last_sync_count,
            'last_error' => $source->last_error,
            'profile_data' => $source->profile_data ?: [],
            'materials_count' => $source->materials_count ?? $source->materials()->count(),
        ];
    }
}
