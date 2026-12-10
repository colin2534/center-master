<?php

namespace App\Services\ContentMaterials;

use App\Models\ContentMaterial;
use App\Services\ContentSources\DouyinMediaUrlSelector;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use App\Services\ContentSources\EveryInfraClient;

class ContentMaterialMediaResolverService
{
    public function __construct(private readonly DouyinMediaUrlSelector $douyinMediaUrlSelector)
    {
    }

    public function resolve(ContentMaterial $material): ContentMaterial
    {
        $client = app(EveryInfraClient::class);
        if ($client->configured() && $material->source_platform === 'douyin') {
            if (filled($material->media_url)) return $material;
            $url = (string) $material->source_url;
            if ($material->source_platform === 'douyin' && filled($material->external_id)) {
                $url = 'https://www.douyin.com/video/'.rawurlencode((string) $material->external_id);
            }
            if ($url === '') return $material;
            $item = $client->call($material->source_platform, $material->source_platform === 'douyin' ? 'video' : 'note', ['url' => $url]);
            $mediaUrl = is_array($item) ? ($item['video_url'] ?? '') : '';
            if (is_string($mediaUrl) && $mediaUrl !== '') {
                $material->forceFill(['media_url' => $mediaUrl])->save();
                return $material->fresh();
            }
            return $material;
        }
        if ($material->source_platform === 'douyin') {
            return $this->resolveDouyin($material);
        }

        if ($material->source_platform === 'xiaohongshu') {
            return $this->resolveXiaohongshu($material);
        }

        return $material;
    }

    private function resolveDouyin(ContentMaterial $material): ContentMaterial
    {
        $sourcePayload = $material->source_payload ?: [];
        if (is_array($sourcePayload)) {
            $embeddedUrl = $this->douyinMediaUrlSelector->select($sourcePayload);
            if (is_string($embeddedUrl) && $embeddedUrl !== '' && $embeddedUrl !== $material->media_url) {
                $material->forceFill(['media_url' => $embeddedUrl])->save();
                return $material->fresh();
            }

            if (filled($material->media_url)) {
                return $material;
            }
        }

        if (!config('services.tikhub.api_key') || !filled($material->external_id)) {
            return $material;
        }

        $response = $this->get('/api/v1/douyin/web/fetch_video_high_quality_play_url', array_filter([
            'aweme_id' => $material->external_id,
            'share_url' => $material->source_url,
            'region' => 'CN',
        ]));

        $payload = $this->payload($response);
        $resolvedUrl = $this->value($payload, [
            'original_video_url',
            'data.original_video_url',
            'video.original_video_url',
            'video_data.original_video_url',
        ]);

        if (!is_string($resolvedUrl) || $resolvedUrl === '') {
            return $material;
        }

        $sourcePayload = $material->source_payload ?: [];
        $sourcePayload['media_resolution'] = [
            'provider' => 'tikhub',
            'endpoint' => 'douyin_high_quality_play_url',
            'resolved_at' => now()->toDateTimeString(),
            'video_id' => $this->value($payload, ['video_id', 'data.video_id']) ?: $material->external_id,
            'file_size' => $this->value($payload, ['file_size', 'video_data.file_size']),
        ];

        $material->forceFill([
            'media_url' => $resolvedUrl,
            'source_payload' => $sourcePayload,
        ])->save();

        return $material->fresh();
    }

    private function resolveXiaohongshu(ContentMaterial $material): ContentMaterial
    {
        if (!config('services.tikhub.api_key') || !filled($material->external_id)) {
            return $material;
        }

        if (filled($material->media_url)) {
            return $material;
        }

        $response = $this->get('/api/v1/xiaohongshu/app_v2/get_video_note_detail', array_filter([
            'note_id' => $material->external_id,
            'share_text' => $material->source_url,
        ]));

        $payload = $this->payload($response);
        $resolvedUrl = $this->value($payload, [
            'video.media.stream.h264.0.master_url',
            'video.media.stream.h264.0.backup_urls.0',
            'video.url',
            'video_url',
            'media.url',
        ]);

        if (!is_string($resolvedUrl) || $resolvedUrl === '') {
            return $material;
        }

        $sourcePayload = $material->source_payload ?: [];
        $sourcePayload['video_note_detail'] = $payload;
        $sourcePayload['media_resolution'] = [
            'provider' => 'tikhub',
            'endpoint' => 'xiaohongshu_video_note_detail',
            'resolved_at' => now()->toDateTimeString(),
        ];

        $material->forceFill([
            'media_url' => $resolvedUrl,
            'source_payload' => $sourcePayload,
        ])->save();

        return $material->fresh();
    }

    private function get(string $path, array $query): array
    {
        $lastConnectionFailed = false;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $response = Http::acceptJson()
                    ->withToken((string) config('services.tikhub.api_key'))
                    ->connectTimeout(10)
                    ->timeout(60)
                    ->retry(2, 400, throw: false)
                    ->get(rtrim((string) config('services.tikhub.base_url'), '/').$path, $query);
            } catch (ConnectionException) {
                $lastConnectionFailed = true;
                if ($attempt < 2) {
                    usleep(400000 * ($attempt + 1));
                    continue;
                }
                break;
            }

            $body = $response->json() ?: [];
            if ($response->successful() && (int) ($body['code'] ?? 200) === 200) {
                return $body;
            }

            if ($attempt < 2) {
                usleep(400000 * ($attempt + 1));
                continue;
            }
        }

        if ($lastConnectionFailed) {
            throw new RuntimeException('视频地址解析服务暂时无法连接，请稍后重试。');
        }

        throw new RuntimeException('视频地址暂时无法解析，请稍后重试。');
    }

    private function payload(array $response): array
    {
        $data = $response['data'] ?? [];

        return is_array($data['data'] ?? null) ? $data['data'] : (is_array($data) ? $data : []);
    }

    private function value(array $data, array $paths): mixed
    {
        foreach ($paths as $path) {
            $value = data_get($data, $path);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
