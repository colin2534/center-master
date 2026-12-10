<?php

namespace App\Http\Controllers\User;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\ContentMaterial;
use App\Models\ContentMaterialFolder;
use App\Models\ContentSource;
use App\Services\ContentMaterials\ContentMaterialBillingService;
use App\Services\ContentMaterials\ContentMaterialMediaCacheService;
use App\Services\ContentSources\MooreWechatContentSourceService;
use App\Services\ContentSources\TikHubContentSourceService;
use App\Support\BackgroundArtisan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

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
            'platform' => 'required|in:xiaohongshu,douyin,wechat',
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

        if ($data['platform'] !== 'wechat' && !config('services.tikhub.api_key') && !($data['platform'] === 'douyin' && app(\App\Services\ContentSources\EveryInfraClient::class)->configured())) {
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
            $this->ensureSyncBalance($userId, $limit, $source->platform !== 'wechat');
            $result = $source->platform === 'wechat'
                ? app(MooreWechatContentSourceService::class)->sync($source, $limit)
                : app(TikHubContentSourceService::class)->sync($source, $limit);
            $newCount = (int) ($result['new_count'] ?? $result['count']);
            $syncFee = app(ContentMaterialBillingService::class)->chargeMaterialSync($userId, $newCount, (int) $source->id);
            $autoMediaPrepareCount = $this->scheduleAutoMediaPreparations($userId, [], $result['auto_transcription_material_ids'] ?? []);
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
                'count' => $newCount,
                'new_count' => $newCount,
                'updated_count' => (int) ($result['updated_count'] ?? 0),
                'fetched_count' => (int) ($result['fetched_count'] ?? $newCount),
                'fee' => $syncFee,
                'auto_preview_cache_count' => $autoMediaPrepareCount,
                'auto_transcription_count' => $autoMediaPrepareCount,
            ],
        ], '账号已添加并完成首次同步。');
    }

    public function resolveWechat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'keyword' => 'required|string|max:1000',
        ]);

        try {
            $result = app(MooreWechatContentSourceService::class)->resolveWechatAccount((string) $data['keyword']);
        } catch (RuntimeException $exception) {
            return $this->Error($exception->getMessage());
        }

        return $this->Success($result, '公众号已识别。');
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
            $this->ensureSyncBalance($userId, $limit, $source->platform !== 'wechat');
            $result = $source->platform === 'wechat'
                ? app(MooreWechatContentSourceService::class)->sync($source, $limit)
                : app(TikHubContentSourceService::class)->sync($source, $limit);
            $newCount = (int) ($result['new_count'] ?? $result['count']);
            $syncFee = app(ContentMaterialBillingService::class)->chargeMaterialSync($userId, $newCount, (int) $source->id);
            $autoMediaPrepareCount = $this->scheduleAutoMediaPreparations($userId, [], $result['auto_transcription_material_ids'] ?? []);
        } catch (RunException|RuntimeException $exception) {
            return $this->Error($exception->getMessage());
        }

        return $this->Success([
            'item' => $this->sourceArray($result['source']),
            'count' => $newCount,
            'new_count' => $newCount,
            'updated_count' => (int) ($result['updated_count'] ?? 0),
            'fetched_count' => (int) ($result['fetched_count'] ?? $newCount),
            'fee' => $syncFee,
            'auto_preview_cache_count' => $autoMediaPrepareCount,
            'auto_transcription_count' => $autoMediaPrepareCount,
        ], "已新增 {$newCount} 条作品。");
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $source = $this->ownedSource($request, $id);
        $source->materials()->where('status', 'inbox')->delete();
        $source->delete();

        return $this->Success(['id' => $id], '对标账号已删除，已入库素材已保留。');
    }

    private function ensureSyncBalance(int $userId, int $limit, bool $withTranscription): void
    {
        $unitFee = ContentMaterialBillingService::MATERIAL_SYNC_FEE
            + ($withTranscription ? ContentMaterialBillingService::TRANSCRIPTION_FEE : 0);

        app(ContentMaterialBillingService::class)->ensureBalance(
            $userId,
            $limit * $unitFee
        );
    }

    private function scheduleAutoMediaPreparations(int $userId, array $previewMaterialIds, array $transcriptionMaterialIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', array_merge($previewMaterialIds, $transcriptionMaterialIds)))));
        if (!$ids) {
            return 0;
        }

        $cache = app(ContentMaterialMediaCacheService::class);
        $materials = ContentMaterial::query()
            ->where('user_id', $userId)
            ->whereIn('id', $ids)
            ->where('content_type', 'video')
            ->get();
        $previewIds = array_flip(array_map('intval', $previewMaterialIds));
        $transcriptionIds = array_flip(array_map('intval', $transcriptionMaterialIds));

        if (!$previewIds && $transcriptionIds) {
            $transcribeMaterials = $materials
                ->filter(fn (ContentMaterial $material) => blank($material->transcript)
                    && !in_array($material->transcription_status, ['processing', 'completed'], true))
                ->values();

            if ($transcribeMaterials->isEmpty()) {
                return 0;
            }

            foreach ($transcribeMaterials as $material) {
                $material->forceFill(['transcription_status' => 'pending', 'transcription_error' => null])->save();
            }

            app(BackgroundArtisan::class)->run('content-materials:prepare-media-batch', array_merge(
                [(string) $userId],
                $transcribeMaterials->pluck('id')->map(fn ($id) => (string) $id)->all(),
                ['--transcribe'],
            ));

            return $transcribeMaterials->count();
        }

        $count = 0;
        foreach ($materials as $material) {
            $shouldCachePreview = isset($previewIds[(int) $material->id]);
            $shouldTranscribe = isset($transcriptionIds[(int) $material->id])
                && blank($material->transcript)
                && !in_array($material->transcription_status, ['processing', 'completed'], true);

            if (!$shouldCachePreview && !$shouldTranscribe) {
                continue;
            }

            if ($shouldCachePreview) {
                $status = $cache->status($material);
                if (in_array($status['status'], ['processing'], true)) {
                    continue;
                }
                if ($status['status'] === 'ready' && !$shouldTranscribe) {
                    continue;
                }
            }

            try {
                if ($shouldCachePreview && ($status['status'] ?? 'missing') !== 'ready') {
                    $cache->markProcessing($material);
                }
                if ($shouldTranscribe) {
                    $material->forceFill(['transcription_status' => 'pending', 'transcription_error' => null])->save();
                }

                $arguments = [(string) $material->id, (string) $userId];
                if ($shouldTranscribe) {
                    $arguments[] = '--transcribe';
                }

                app(BackgroundArtisan::class)->run('content-materials:prepare-media', $arguments);
                $count++;
            } catch (\Throwable) {
                // Media preparation is a background acceleration task; do not block account sync.
            }
        }

        return $count;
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
            'last_synced_at' => $source->last_synced_at?->timezone(config('app.local_timezone', 'Asia/Shanghai'))->toDateTimeString(),
            'last_sync_status' => $source->last_sync_status,
            'last_sync_count' => $source->last_sync_count,
            'last_error' => $source->last_error,
            'profile_data' => $source->profile_data ?: [],
            'materials_count' => $source->materials_count ?? $source->materials()->count(),
        ];
    }
}
