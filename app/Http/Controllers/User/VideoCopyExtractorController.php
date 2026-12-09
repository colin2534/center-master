<?php

namespace App\Http\Controllers\User;

use App\Exceptions\RunException;
use App\Http\Controllers\Controller;
use App\Models\ContentMaterial;
use App\Services\ContentMaterials\ContentMaterialBillingService;
use App\Services\ContentMaterials\SharedVideoLinkService;
use App\Support\BackgroundArtisan;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class VideoCopyExtractorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = ContentMaterial::query()
            ->where('user_id', (int) $request->user('web')->id)
            ->where(function ($query) {
                $query->where('source_method', 'link')->orWhereNotNull('link_extracted_at');
            })
            ->where('content_type', 'video')
            ->with('folder:id,name,color')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (ContentMaterial $material) => $material->toMaterialArray(true))
            ->values();

        return $this->Success(['items' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['share_text' => ['required', 'string', 'max:3000']]);
        $userId = (int) $request->user('web')->id;

        try {
            $result = app(SharedVideoLinkService::class)->extract($userId, $data['share_text']);
            $material = $result['material'];
            $originalStatus = $material->transcription_status;

            if (blank($material->transcript) && !in_array($material->transcription_status, ['processing', 'completed'], true)) {
                if (!config('app.internal_brand')) app(ContentMaterialBillingService::class)->ensureBalance($userId, ContentMaterialBillingService::TRANSCRIPTION_FEE);
                $material->forceFill(['transcription_status' => 'pending', 'transcription_error' => null])->save();
            }

            $shouldSchedule = !$result['reused']
                || !in_array($originalStatus, ['pending', 'processing', 'completed'], true);

            if ($material->transcription_status === 'pending' && $shouldSchedule) {
                app(BackgroundArtisan::class)->run('content-materials:prepare-media', [
                    (string) $material->id, (string) $userId,
                ]);
                app(BackgroundArtisan::class)->run('content-materials:prepare-media', [
                    (string) $material->id, (string) $userId, '--transcribe',
                ]);
            }
        } catch (QueryException $exception) {
            Log::error('Video copy extraction failed.', [
                'user_id' => $userId,
                'exception' => $exception,
            ]);

            return $this->Error('视频解析暂时未完成，请稍后重试；不会重复扣费。');
        } catch (RunException|RuntimeException $exception) {
            return $this->Error($exception->getMessage());
        } catch (Throwable $exception) {
            Log::error('Video copy extraction failed.', [
                'user_id' => $userId,
                'exception' => $exception,
            ]);

            return $this->Error('视频解析暂时未完成，请稍后重试；不会重复扣费。');
        }

        return $this->Success([
            'material' => $material->fresh()->load('folder:id,name,color')->toMaterialArray(true),
            'reused' => (bool) $result['reused'],
            'preview_url' => $material->media_url,
        ], $result['reused'] ? '已读取原有素材。' : '视频已解析，正在转录口播。');
    }
}
