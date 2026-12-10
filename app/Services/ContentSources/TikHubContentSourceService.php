<?php

namespace App\Services\ContentSources;

use App\Models\ContentMaterial;
use App\Models\ContentMaterialMetricSnapshot;
use App\Models\ContentSource;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TikHubContentSourceService
{
    public function __construct(private readonly DouyinMediaUrlSelector $douyinMediaUrlSelector)
    {
    }

    public function sync(ContentSource $source, int $limit = 12): array
    {
        if (!config('services.tikhub.api_key') && !($source->platform === 'douyin' && app(EveryInfraClient::class)->configured())) {
            throw new RuntimeException('素材同步服务尚未配置，请联系管理员完成配置后再试。');
        }

        try {
            $result = match ($source->platform) {
                'xiaohongshu' => $this->syncXiaohongshu($source, $limit),
                'douyin' => $this->syncDouyin($source, $limit),
                'wechat' => $this->syncWechat($source, $limit),
                default => throw new RuntimeException('当前仅支持小红书、抖音和公众号对标账号。'),
            };

            $source->forceFill([
                'name' => $result['profile']['name'] ?: $source->name,
                'external_id' => $result['profile']['external_id'] ?: $source->external_id,
                'avatar_url' => $result['profile']['avatar_url'] ?: $source->avatar_url,
                'profile_data' => $result['profile']['profile_data'],
                'last_synced_at' => now(),
                'last_sync_status' => 'success',
                'last_sync_count' => $result['new_count'] ?? $result['count'],
                'last_error' => null,
            ])->save();

            return $result + ['source' => $source->fresh()];
        } catch (\Throwable $exception) {
            $message = $exception instanceof QueryException
                ? '素材同步暂时未完成，请稍后重试。'
                : $exception->getMessage();
            $source->forceFill(['last_sync_status' => 'failed', 'last_error' => $message])->save();
            throw new RuntimeException($message, previous: $exception);
        }
    }

    public function resolveWechatAccount(string $keyword): array
    {
        if (!config('services.tikhub.api_key')) {
            throw new RuntimeException('素材同步服务尚未配置，请联系管理员完成配置后再试。');
        }

        $keyword = trim($keyword);
        if ($keyword === '') {
            throw new RuntimeException('请输入公众号名称或公众号文章链接。');
        }

        $ghUsername = $this->extractWechatGhUsername($keyword);
        $articleDetail = [];
        $looksLikeArticleUrl = preg_match('/mp\.weixin\.qq\.com\/s/i', $keyword) === 1;
        if (!$ghUsername && $looksLikeArticleUrl) {
            $articleDetail = $this->wechatArticleDetail($keyword);
            $ghUsername = (string) ($this->value($articleDetail, [
                'content.user_name',
                'user_name',
                'gh_username',
                'gh_id',
                'account.user_name',
            ]) ?: '');
        }

        if (!$ghUsername && $looksLikeArticleUrl) {
            throw new RuntimeException('该文章链接没有识别到公众号标识，请换一篇该公众号文章链接，或改用公众号名称识别。');
        }

        if ($ghUsername) {
            $profile = $this->payload($this->post('/api/v1/wechat_mp/v2/fetch_account_profile', [
                'username' => $ghUsername,
                'raw' => false,
            ]));

            return $this->resolvedWechatProfile($profile + $articleDetail, $ghUsername, 'article_or_id');
        }

        $response = $this->post('/api/v1/wechat_search/v2/fetch_search', [
            'keyword' => $keyword,
            'business_type' => 'account',
            'sort' => 0,
            'publish_time' => 0,
            'offset' => 0,
            'cursor' => '',
            'raw' => true,
        ]);
        $items = $this->list($response, [
            'items',
            'list',
            'results',
            'data.items',
            'data.list',
            'data.results',
            'object',
            'data.object',
        ]);

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $candidateGh = (string) ($this->value($item, [
                'jumpInfo.userName',
                'jump_info.userName',
                'jump_info.user_name',
                'userName',
                'user_name',
                'gh_username',
                'gh_id',
            ]) ?: '');
            if ($candidateGh === '') {
                continue;
            }

            return $this->resolvedWechatProfile($item, $candidateGh, 'name_search');
        }

        throw new RuntimeException('没有识别到公众号标识，请换用更完整的公众号名称，或粘贴该公众号任意一篇文章链接后重试。');
    }

    private function syncXiaohongshu(ContentSource $source, int $limit): array
    {
        $profile = $this->payload($this->get('/api/v1/xiaohongshu/app_v2/get_user_info', array_filter([
            'user_id' => $source->external_id,
            'share_text' => $source->external_id ? null : $source->source_url,
        ])));
        $externalId = (string) ($this->value($profile, ['user_id', 'user.id', 'id']) ?: $source->external_id);
        if (!$externalId) {
            throw new RuntimeException('未能识别该小红书账号，请确认主页链接完整且可公开访问。');
        }
        $response = $this->get('/api/v1/xiaohongshu/app_v2/get_user_posted_notes', ['user_id' => $externalId]);
        $items = array_slice($this->list($response, ['data.notes', 'notes', 'data.data.notes', 'items']), 0, min(max($limit, 1), 20));

        $persisted = $this->persist($source, 'xiaohongshu', $items, $profile);

        return [
            'count' => $persisted['count'],
            'new_count' => $persisted['new_count'],
            'updated_count' => $persisted['updated_count'],
            'fetched_count' => $persisted['fetched_count'],
            'auto_preview_material_ids' => $persisted['auto_preview_material_ids'],
            'auto_transcription_material_ids' => $persisted['auto_transcription_material_ids'],
            'profile' => $this->profile($profile, $externalId),
        ];
    }

    private function syncDouyin(ContentSource $source, int $limit): array
    {
        $secUserId = $source->external_id ?: $this->extractSecUserId($source->source_url);
        $everyInfra = app(EveryInfraClient::class);
        if ($everyInfra->configured()) {
            if (! $secUserId) throw new RuntimeException('请填写抖音账号 sec_user_id，或粘贴包含 /user/MS4w... 的主页链接。');
            $profile = $everyInfra->call('douyin', 'profile', ['user_id' => $secUserId]);
            $items = $everyInfra->call('douyin', 'user_posts', ['user_id' => $secUserId]);
            $profile = is_array($profile) ? $profile : [];
            $items = is_array($items) && array_is_list($items) ? array_slice($items, 0, min(max($limit, 1), 20)) : [];
            $persisted = $this->persist($source, 'douyin', $items, $profile);
            return $persisted + ['profile' => $this->profile($profile, $secUserId)];
        }
        if (!$secUserId && $source->source_url) {
            $resolved = $this->get('/api/v1/douyin/web/get_sec_user_id', ['url' => $source->source_url]);
            $secUserId = (string) ($this->value($this->payload($resolved), ['sec_user_id', 'data.sec_user_id', 'sec_uid']) ?: '');
        }
        if (!$secUserId) {
            throw new RuntimeException('抖音账号需要填写 sec_user_id，或粘贴包含 /user/MS4w... 的主页链接。');
        }
        $profile = $this->payload($this->get('/api/v1/douyin/web/handler_user_profile', ['sec_user_id' => $secUserId]));
        $response = $this->get('/api/v1/douyin/web/fetch_user_post_videos', [
            'sec_user_id' => $secUserId, 'max_cursor' => 0, 'count' => min(max($limit, 1), 20), 'filter_type' => 0,
        ]);
        $items = array_slice($this->list($response, ['aweme_list', 'data.aweme_list', 'data.data.aweme_list', 'items']), 0, min(max($limit, 1), 20));

        $persisted = $this->persist($source, 'douyin', $items, $profile);

        return [
            'count' => $persisted['count'],
            'new_count' => $persisted['new_count'],
            'updated_count' => $persisted['updated_count'],
            'fetched_count' => $persisted['fetched_count'],
            'auto_preview_material_ids' => $persisted['auto_preview_material_ids'],
            'auto_transcription_material_ids' => $persisted['auto_transcription_material_ids'],
            'profile' => $this->profile($profile, $secUserId),
        ];
    }

    private function syncWechat(ContentSource $source, int $limit): array
    {
        $ghUsername = $source->external_id ?: $this->extractWechatGhUsername($source->source_url);
        if (!$ghUsername) {
            throw new RuntimeException('公众号需要填写 gh_username，或粘贴包含 gh_... 的公众号链接。');
        }

        $profile = $this->payload($this->post('/api/v1/wechat_mp/v2/fetch_account_profile', [
            'username' => $ghUsername,
            'raw' => false,
        ]));
        $response = $this->post('/api/v1/wechat_mp/v2/fetch_account_articles', [
            'username' => $ghUsername,
            'page' => 1,
            'page_size' => min(max($limit, 10), 20),
            'raw' => false,
        ]);
        $items = array_slice($this->list($response, [
            'articles',
            'items',
            'list',
            'article_list',
            'data.articles',
            'data.items',
            'data.list',
            'data.article_list',
        ]), 0, min(max($limit, 1), 20));

        $persisted = $this->persist($source, 'wechat', $items, $profile);

        return [
            'count' => $persisted['count'],
            'new_count' => $persisted['new_count'],
            'updated_count' => $persisted['updated_count'],
            'fetched_count' => $persisted['fetched_count'],
            'auto_preview_material_ids' => [],
            'auto_transcription_material_ids' => [],
            'profile' => $this->profile($profile, $ghUsername),
        ];
    }

    private function persist(ContentSource $source, string $platform, array $items, array $profile): array
    {
        $fetchedCount = 0;
        $newCount = 0;
        $updatedCount = 0;
        $autoPreviewMaterialIds = [];
        $autoTranscriptionMaterialIds = [];
        foreach ($items as $item) {
            if (!is_array($item)) continue;
            $data = match ($platform) {
                'xiaohongshu' => $this->xiaohongshuItem($item, $profile),
                'douyin' => $this->douyinItem($item, $profile),
                'wechat' => $this->wechatItem($item, $profile),
                default => [],
            };
            if (!$data['external_id']) continue;
            $fetchedCount++;

            $material = ContentMaterial::query()
                ->where('user_id', $source->user_id)
                ->where('source_platform', $platform)
                ->where('external_id', $data['external_id'])
                ->first();
            $isNew = !$material;

            $incoming = $data + [
                'user_id' => $source->user_id,
                'source_platform' => $platform,
                'content_source_id' => $source->id,
                'source_method' => 'benchmark_account',
                'last_synced_at' => now(),
            ];

            if ($material) {
                // Sync refreshes public data only; it must not undo a manual review or folder selection.
                $material->fill($incoming + ['folder_id' => $material->folder_id ?: $source->folder_id])->save();
                $updatedCount++;
            } else {
                $material = ContentMaterial::query()->create($incoming + [
                    'status' => 'inbox',
                    'folder_id' => $source->folder_id,
                    'first_collected_at' => now(),
                ]);
                $newCount++;
            }
            if ($data['metrics']) {
                ContentMaterialMetricSnapshot::query()->create([
                    'content_material_id' => $material->id, 'metrics' => $data['metrics'], 'captured_at' => now(),
                ]);
            }
            if ($isNew && $material->content_type === 'video') {
                $autoPreviewMaterialIds[] = (int) $material->id;
            }
            if (
                $isNew
                &&
                $material->content_type === 'video'
                && blank($material->transcript)
                && $material->transcription_status !== 'completed'
            ) {
                $autoTranscriptionMaterialIds[] = (int) $material->id;
            }
        }

        return [
            'count' => $newCount,
            'new_count' => $newCount,
            'updated_count' => $updatedCount,
            'fetched_count' => $fetchedCount,
            'auto_preview_material_ids' => array_values(array_unique($autoPreviewMaterialIds)),
            'auto_transcription_material_ids' => array_values(array_unique($autoTranscriptionMaterialIds)),
        ];
    }

    private function xiaohongshuItem(array $item, array $profile): array
    {
        $cover = $this->value($item, ['cover.url', 'cover', 'image_list.0.url_default', 'image_list.0.url', 'image_url']);
        return [
            'external_id' => (string) $this->value($item, ['note_id', 'id']),
            'source_url' => $this->value($item, ['share_url', 'note_url', 'url']),
            'content_type' => ($this->value($item, ['type', 'note_type', 'media_type']) === 'video' || ($item['is_video'] ?? false)) ? 'video' : 'image_text',
            'title' => $this->value($item, ['display_title', 'title', 'desc', 'content']),
            'original_text' => $this->value($item, ['desc', 'content', 'text']),
            'author_name' => $this->value($item, ['user.nickname', 'author.nickname', 'author_name']) ?: $this->value($profile, ['nickname', 'user.nickname']),
            'author_external_id' => $this->value($item, ['user.user_id', 'author.user_id', 'author_id']) ?: $this->value($profile, ['user_id', 'user.id']),
            'author_avatar_url' => $this->value($item, ['user.avatar', 'author.avatar']) ?: $this->value($profile, ['image', 'avatar', 'avatar_url']),
            'cover_url' => is_string($cover) ? $cover : null,
            'media_url' => $this->value($item, ['video.media.stream.h264.0.master_url', 'video.url', 'video_url']),
            'duration_seconds' => $this->seconds($this->value($item, ['video.duration', 'video.duration_ms', 'duration_seconds'])),
            'hashtags' => $this->strings($this->value($item, ['topics', 'tag_list', 'tags', 'hashtags'])),
            'metrics' => $this->metricMap($item, ['likes' => ['liked_count', 'interact_info.liked_count', 'like_count'], 'collects' => ['collected_count', 'interact_info.collected_count', 'collect_count'], 'comments' => ['comment_count', 'interact_info.comment_count'], 'shares' => ['share_count', 'interact_info.share_count']]),
            'source_payload' => $item,
            'published_at' => $this->date($this->value($item, ['time', 'create_time', 'publish_time', 'posted_at'])),
        ];
    }

    private function douyinItem(array $item, array $profile): array
    {
        return [
            'external_id' => (string) $this->value($item, ['aweme_id', 'id']),
            'source_url' => $this->value($item, ['share_url', 'share_info.share_url', 'url']),
            'content_type' => 'video',
            'title' => $this->value($item, ['desc', 'title', 'text']),
            'original_text' => $this->value($item, ['desc', 'text']),
            'author_name' => $this->value($item, ['author.nickname', 'author_name']) ?: $this->value($profile, ['user.nickname', 'nickname']),
            'author_external_id' => $this->value($item, ['author.sec_uid', 'author.uid', 'author_id']),
            'author_avatar_url' => $this->value($item, ['author.avatar_thumb.url_list.0', 'author.avatar_medium.url_list.0', 'author_avatar_url']),
            'cover_url' => $this->value($item, ['video.cover.url_list.0', 'video.origin_cover.url_list.0', 'cover_image_url']),
            'media_url' => $this->douyinMediaUrlSelector->select($item) ?: $this->value($item, ['video_url']),
            'duration_seconds' => $this->seconds($this->value($item, ['video.duration', 'duration_seconds'])),
            'hashtags' => $this->strings($this->value($item, ['text_extra', 'hashtags'])),
            'metrics' => $this->metricMap($item, ['likes' => ['statistics.digg_count', 'like_count'], 'comments' => ['statistics.comment_count', 'comment_count'], 'shares' => ['statistics.share_count', 'share_count'], 'plays' => ['statistics.play_count']]),
            'source_payload' => $item,
            'published_at' => $this->date($this->value($item, ['create_time', 'posted_at'])),
        ];
    }

    private function wechatItem(array $item, array $profile): array
    {
        $url = (string) ($this->value($item, ['url', 'link', 'content_url', 'article_url', 'source_url']) ?: '');
        $appMsgId = (string) ($this->value($item, ['appmsgid', 'app_msg_id', 'msgid', 'aid', 'id']) ?: '');
        $itemIndex = (string) ($this->value($item, ['itemidx', 'item_idx', 'idx']) ?: '');
        $externalId = $appMsgId ? $appMsgId.($itemIndex !== '' ? ':'.$itemIndex : '') : ($url ? md5($url) : '');
        $detail = $this->wechatArticleDetail($url);
        $merged = array_replace_recursive($item, ['detail' => $detail]);
        $cover = $this->value($merged, ['cover', 'cover_url', 'cdn_url', 'pic_url', 'thumb_url', 'image', 'detail.cover', 'detail.cover_url']);
        $plainText = $this->value($merged, [
            'detail.content_text',
            'detail.text',
            'detail.content',
            'content_text',
            'text',
            'content',
            'digest',
            'summary',
            'desc',
        ]);

        return [
            'external_id' => $externalId,
            'source_url' => $url ?: null,
            'content_type' => 'image_text',
            'title' => $this->value($merged, ['title', 'detail.title', 'digest', 'summary']),
            'original_text' => is_string($plainText) ? trim($plainText) : null,
            'author_name' => $this->value($merged, ['author', 'nickname', 'mp_name', 'detail.author'])
                ?: $this->value($profile, ['nickname', 'name', 'mp_name', 'account_name']),
            'author_external_id' => $this->value($merged, ['gh_username', 'gh_id'])
                ?: $this->value($profile, ['gh_username', 'gh_id']),
            'author_avatar_url' => $this->value($profile, ['avatar', 'avatar_url', 'head_img', 'headimg']),
            'cover_url' => is_string($cover) ? $cover : null,
            'media_url' => null,
            'duration_seconds' => null,
            'hashtags' => $this->strings($this->value($merged, ['tags', 'keywords', 'detail.tags', 'detail.keywords'])),
            'metrics' => $this->metricMap($merged, [
                'reads' => ['read_num', 'read_count', 'detail.read_num'],
                'likes' => ['like_num', 'like_count', 'detail.like_num'],
                'comments' => ['comment_count', 'detail.comment_count'],
                'shares' => ['share_count', 'detail.share_count'],
            ]),
            'source_payload' => $merged,
            'published_at' => $this->date($this->value($merged, ['publish_time', 'create_time', 'datetime', 'detail.publish_time'])),
        ];
    }

    private function profile(array $profile, string $fallback): array
    {
        return [
            'name' => (string) ($this->value($profile, ['nickname', 'name', 'mp_name', 'account_name', 'user.nickname', 'author.nickname']) ?: $fallback),
            'external_id' => (string) ($this->value($profile, ['user_id', 'user.id', 'sec_uid', 'author.sec_uid', 'gh_username', 'gh_id', 'fakeid']) ?: $fallback),
            'avatar_url' => $this->value($profile, ['image', 'avatar', 'avatar_url', 'head_img', 'headimg', 'user.avatar_thumb.url_list.0', 'author.avatar_thumb.url_list.0']),
            'profile_data' => [
                'followers' => $this->value($profile, ['fans', 'fans_count', 'user.follower_count', 'author.follower_count', 'follower_count']),
                'works' => $this->value($profile, ['note_count', 'user.aweme_count', 'aweme_count', 'article_count', 'video_count', 'post_count']),
                'description' => $this->value($profile, ['desc', 'description', 'intro', 'signature', 'user.signature', 'bio']),
            ],
        ];
    }

    private function wechatArticleDetail(string $url): array
    {
        if ($url === '') {
            return [];
        }

        try {
            return $this->payload($this->post('/api/v1/wechat_mp/v2/fetch_article_detail', [
                'url' => $url,
                'raw' => false,
            ]));
        } catch (\Throwable) {
            return [];
        }
    }

    private function resolvedWechatProfile(array $profile, string $ghUsername, string $source): array
    {
        $ghUsername = trim($ghUsername);
        if ($ghUsername === '') {
            throw new RuntimeException('没有识别到公众号标识，请换用公众号文章链接后重试。');
        }

        return [
            'platform' => 'wechat',
            'external_id' => $ghUsername,
            'name' => (string) ($this->value($profile, [
                'nickname',
                'name',
                'title',
                'account_name',
                'content.nick_name',
                'jumpInfo.wording.title',
                'jump_info.wording.title',
            ]) ?: $ghUsername),
            'avatar_url' => $this->value($profile, [
                'avatar',
                'head_img',
                'headimg',
                'headimgurl',
                'content.round_head_img',
                'jumpInfo.wording.pic',
                'jump_info.wording.pic',
            ]),
            'description' => (string) ($this->value($profile, [
                'description',
                'desc',
                'signature',
                'intro',
                'content.desc',
                'jumpInfo.wording.desc',
                'jump_info.wording.desc',
            ]) ?: ''),
            'resolve_source' => $source,
            'profile_data' => $profile,
        ];
    }

    private function get(string $path, array $query): array
    {
        $lastConnectionFailed = false;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $response = Http::acceptJson()->withToken((string) config('services.tikhub.api_key'))->timeout(35)->retry(2, 400, throw: false)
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
            throw new RuntimeException('素材同步暂时无法连接，请稍后再试。');
        }
        throw new RuntimeException('素材同步失败，请检查账号链接或账号标识后重试。');
    }

    private function post(string $path, array $payload): array
    {
        $lastConnectionFailed = false;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $response = Http::acceptJson()->withToken((string) config('services.tikhub.api_key'))->timeout(35)->retry(2, 400, throw: false)
                    ->post(rtrim((string) config('services.tikhub.base_url'), '/').$path, $payload);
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
            throw new RuntimeException('公众号识别服务暂时无法连接，请稍后再试。');
        }
        throw new RuntimeException('公众号识别失败，请检查名称或文章链接后重试。');
    }

    private function payload(array $response): array { $data = $response['data'] ?? []; return is_array($data['data'] ?? null) ? $data['data'] : (is_array($data) ? $data : []); }
    private function list(array $response, array $paths): array { $data = $response['data'] ?? []; foreach ($paths as $path) { $value = data_get($data, $path); if (is_array($value) && array_is_list($value)) return $value; } return []; }
    private function value(array $data, array $paths): mixed { foreach ($paths as $path) { $value = data_get($data, $path); if ($value !== null && $value !== '') return $value; } return null; }
    private function metricMap(array $data, array $map): array { $out = []; foreach ($map as $key => $paths) { $value = $this->value($data, $paths); if (is_numeric($value)) $out[$key] = (int) $value; } return $out; }
    private function seconds(mixed $value): ?int { return is_numeric($value) ? (int) ($value > 1000 ? round($value / 1000) : $value) : null; }
    private function date(mixed $value): mixed { return is_numeric($value) ? now()->setTimestamp((int) $value) : ($value ?: null); }
    private function strings(mixed $value): array { if (!is_array($value)) return []; return collect($value)->map(fn ($item) => is_array($item) ? ($item['name'] ?? $item['hashtag_name'] ?? null) : $item)->filter(fn ($item) => is_string($item) && $item !== '')->values()->all(); }
    private function extractSecUserId(?string $value): ?string
    {
        if (!$value) return null;
        $text = urldecode(trim($value));
        if (preg_match('/\/user\/([^\/?#]+)/', $text, $matches)) return $matches[1];
        if (preg_match('/(?:sec_uid|sec_user_id)=([^&]+)/', $text, $matches)) return $matches[1];
        return str_starts_with($text, 'MS4w') ? $text : null;
    }

    private function extractWechatGhUsername(?string $value): ?string
    {
        if (!$value) return null;
        $text = urldecode(trim($value));
        if (preg_match('/(gh_[A-Za-z0-9_-]+)/', $text, $matches)) return $matches[1];
        if (preg_match('/(?:gh_username|gh_id)=([^&]+)/', $text, $matches)) return $matches[1];
        return str_starts_with($text, 'gh_') ? $text : null;
    }
}
