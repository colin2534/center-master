<?php

namespace App\Services\ContentMaterials;

use App\Models\ContentMaterial;
use App\Services\ContentSources\DouyinMediaUrlSelector;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SharedVideoLinkService
{
    public function __construct(
        private readonly DouyinMediaUrlSelector $douyinMediaUrlSelector,
        private readonly ContentMaterialBillingService $billing,
    ) {
    }

    public function extract(int $userId, string $shareText): array
    {
        $url = $this->extractUrl($shareText);
        $existing = ContentMaterial::query()
            ->where('user_id', $userId)
            ->where('source_method', 'link')
            ->where('source_url', $url)
            ->first();

        if ($existing) {
            if (!$existing->link_extracted_at) {
                $existing->forceFill(['link_extracted_at' => now()])->save();
            }
            return ['material' => $existing->fresh(), 'reused' => true];
        }

        $platform = $this->platform($url);
        $this->billing->ensureBalance(
            $userId,
            ContentMaterialBillingService::MATERIAL_SYNC_FEE + ContentMaterialBillingService::TRANSCRIPTION_FEE,
        );

        $payload = $platform === 'manual' ? ['direct_media_url' => $url] : $this->request($platform, $url);
        $item = $this->contentItem($payload);
        $mediaUrl = $platform === 'douyin'
            ? $this->douyinMediaUrlSelector->select($item)
            : $this->value($item, $this->mediaPaths($platform));
        $mediaUrl = is_string($mediaUrl) ? trim($mediaUrl) : '';

        if ($mediaUrl === '') {
            throw new RuntimeException('没有解析到可播放的视频地址，请确认作品公开可访问后重试。');
        }

        $externalId = (string) ($this->value($item, [
            'aweme_id', 'note_id', 'photo_id', 'photoId', 'video_id', 'id', 'item_id',
        ]) ?: hash('sha256', $url));

        $material = ContentMaterial::query()->firstOrCreate([
            'user_id' => $userId,
            'source_platform' => $platform,
            'external_id' => $externalId,
        ], [
            'source_method' => 'link',
            'source_url' => $url,
            'content_type' => 'video',
            'status' => 'inbox',
            'title' => (string) ($this->value($item, ['desc', 'title', 'display_title', 'caption', 'name']) ?: '待整理的视频素材'),
            'original_text' => (string) ($this->value($item, ['desc', 'content', 'description', 'caption']) ?: ''),
            'author_name' => $this->value($item, ['author.nickname', 'user.nickname', 'author.name', 'user.name']),
            'cover_url' => $this->value($item, [
                'video.cover.url_list.0', 'video.origin_cover.url_list.0', 'cover.url', 'cover',
                'image_list.0.url_default', 'photo.coverUrls.0.url',
            ]),
            'media_url' => $mediaUrl,
            'duration_seconds' => $this->seconds($this->value($item, ['video.duration', 'duration', 'duration_ms', 'photo.duration'])),
            'hashtags' => $this->hashtags($this->value($item, ['text_extra', 'topics', 'tag_list', 'tags'])),
            'source_payload' => $item,
            'transcription_status' => 'pending',
            'first_collected_at' => now(),
            'last_synced_at' => now(),
            'link_extracted_at' => now(),
        ]);

        if (!$material->wasRecentlyCreated) {
            if (!$material->link_extracted_at) {
                $material->forceFill(['link_extracted_at' => now()])->save();
            }

            return ['material' => $material->fresh(), 'reused' => true];
        }

        $this->billing->chargeLinkExtraction($userId, (int) $material->id);

        return ['material' => $material->fresh(), 'reused' => false];
    }

    private function request(string $platform, string $url): array
    {
        if (!config('services.tikhub.api_key')) {
            throw new RuntimeException('视频解析服务尚未配置，请联系管理员。');
        }

        [$path, $query] = match ($platform) {
            'douyin' => ['/api/v1/hybrid/video_data', ['url' => $url]],
            'tiktok' => ['/api/v1/tiktok/app/v3/fetch_one_video_by_share_url', ['share_url' => $url]],
            'xiaohongshu' => ['/api/v1/xiaohongshu/app_v2/get_video_note_detail', ['share_text' => $url]],
            'kuaishou' => ['/api/v1/kuaishou/web/fetch_one_video_by_url', ['url' => $url]],
            default => throw new RuntimeException('当前链接平台暂不支持自动解析。'),
        };

        try {
            $response = Http::acceptJson()
                ->withToken((string) config('services.tikhub.api_key'))
                ->connectTimeout(10)
                ->timeout(45)
                ->retry(1, 400, throw: false)
                ->get(rtrim((string) config('services.tikhub.base_url'), '/').$path, $query);
        } catch (ConnectionException) {
            throw new RuntimeException('视频解析服务暂时无法连接，请稍后重试。');
        }

        $body = $response->json() ?: [];
        if (!$response->successful() || (int) ($body['code'] ?? 200) !== 200) {
            throw new RuntimeException('视频链接解析失败，请检查链接后重试。');
        }

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    private function contentItem(array $payload): array
    {
        $item = $payload;
        for ($i = 0; $i < 4; $i++) {
            foreach (['data', 'aweme_detail', 'note', 'item', 'photo'] as $key) {
                if (is_array($item[$key] ?? null) && !array_is_list($item[$key])) {
                    $item = $item[$key];
                    continue 2;
                }
            }
            break;
        }

        return $item;
    }

    private function mediaPaths(string $platform): array
    {
        return match ($platform) {
            'xiaohongshu' => [
                'video.media.stream.h264.0.master_url', 'video.media.stream.h264.0.backup_urls.0',
                'video.media.video_list.0.master_url', 'video.url', 'video_url', 'master_url',
            ],
            'kuaishou' => ['photoUrl', 'photo_url', 'video.url', 'video_url', 'play_url', 'url'],
            'tiktok' => ['video.play_addr.url_list.0', 'video.download_addr.url_list.0', 'video_url', 'play_url'],
            'manual' => ['direct_media_url'],
            default => ['video_url', 'play_url', 'url'],
        };
    }

    private function extractUrl(string $text): string
    {
        if (!preg_match('~https?://[^\\s<>"\']+~i', trim($text), $matches)) {
            throw new RuntimeException('请粘贴包含 http 或 https 的视频分享链接。');
        }

        return rtrim($matches[0], "，。！？,.!?)）]】");
    }

    private function platform(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return match (true) {
            str_contains($host, 'douyin.com') => 'douyin',
            str_contains($host, 'xiaohongshu.com'), str_contains($host, 'xhslink.com') => 'xiaohongshu',
            str_contains($host, 'kuaishou.com') => 'kuaishou',
            str_contains($host, 'tiktok.com') => 'tiktok',
            preg_match('/\.(mp4|mov|webm|m3u8)$/i', (string) parse_url($url, PHP_URL_PATH)) === 1 => 'manual',
            default => throw new RuntimeException('首版支持抖音、小红书、快手、TikTok和直接视频地址。'),
        };
    }

    private function value(array $data, array $paths): mixed
    {
        foreach ($paths as $path) {
            $value = data_get($data, $path);
            if ($value !== null && $value !== '') return $value;
        }

        return null;
    }

    private function seconds(mixed $value): ?int
    {
        return is_numeric($value) ? (int) ((float) $value > 1000 ? round((float) $value / 1000) : $value) : null;
    }

    private function hashtags(mixed $value): array
    {
        if (!is_array($value)) return [];

        return collect($value)->map(fn ($item) => is_array($item)
            ? ($item['hashtag_name'] ?? $item['name'] ?? $item['tag_name'] ?? null)
            : $item
        )->filter(fn ($item) => is_string($item) && $item !== '')->values()->all();
    }
}
