<?php

namespace App\Services\TopicRadar;

use Carbon\CarbonImmutable;

class TopicRadarDiscoveryNormalizer
{
    public function normalize(string $platform, string $sourceType, array $payload): array
    {
        $externalId = $this->externalId($platform, $payload);
        $hashtags = $this->hashtags($platform, $payload);

        return [
            'platform' => $platform,
            'source_type' => $sourceType,
            'external_id' => $externalId,
            'identity_hash' => hash('sha256', $platform.':'.$externalId),
            'url' => $this->value($payload, $this->urlPaths($platform)),
            'title' => $this->value($payload, $this->titlePaths($platform)),
            'summary' => $this->value($payload, $this->summaryPaths($platform)),
            'author_name' => $this->value($payload, $this->authorNamePaths($platform)),
            'author_external_id' => $this->value($payload, $this->authorIdPaths($platform)),
            'cover_url' => $this->value($payload, $this->coverPaths($platform)),
            'published_at' => $this->date($this->value($payload, $this->publishedAtPaths($platform))),
            'metrics' => $this->metrics($platform, $payload),
            'hashtags' => $hashtags,
            'suggested_keywords' => $hashtags,
            'raw' => $payload,
        ];
    }

    private function externalId(string $platform, array $payload): string
    {
        if ($platform === 'wechat') {
            $articleId = (string) ($this->value($payload, ['appmsgid', 'app_msg_id', 'msgid', 'aid', 'id']) ?: '');
            $itemIndex = (string) ($this->value($payload, ['itemidx', 'item_idx', 'idx']) ?: '');
            if ($articleId !== '') {
                return $articleId.($itemIndex !== '' ? ':'.$itemIndex : '');
            }
            $url = (string) ($this->value($payload, $this->urlPaths($platform)) ?: '');
            if ($url !== '') {
                return md5($url);
            }
        }

        $externalId = (string) ($this->value($payload, match ($platform) {
            'douyin' => ['aweme_id', 'id'],
            'xiaohongshu' => ['note_id', 'id'],
            default => ['id'],
        }) ?: '');

        return $externalId !== '' ? $externalId : hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function urlPaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['share_url', 'share_info.share_url', 'url'],
            'xiaohongshu' => ['share_url', 'note_url', 'url'],
            'wechat' => ['url', 'link', 'content_url', 'article_url', 'source_url'],
            default => ['url'],
        };
    }

    private function titlePaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['desc', 'title'],
            'xiaohongshu' => ['display_title', 'title', 'desc', 'content'],
            'wechat' => ['title', 'digest', 'summary'],
            default => ['title'],
        };
    }

    private function summaryPaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['desc', 'title'],
            'xiaohongshu' => ['desc', 'content', 'display_title', 'title'],
            'wechat' => ['digest', 'summary', 'desc', 'content_text', 'content', 'title'],
            default => ['summary', 'description', 'title'],
        };
    }

    private function authorNamePaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['author.nickname'],
            'xiaohongshu' => ['user.nickname', 'author.nickname'],
            'wechat' => ['author', 'nickname', 'mp_name', 'account_name'],
            default => ['author_name'],
        };
    }

    private function authorIdPaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['author.sec_uid', 'author.uid'],
            'xiaohongshu' => ['user.user_id', 'author.user_id'],
            'wechat' => ['gh_username', 'gh_id', 'fakeid'],
            default => ['author_external_id'],
        };
    }

    private function coverPaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['video.cover.url_list.0', 'video.origin_cover.url_list.0'],
            'xiaohongshu' => ['cover.url', 'cover', 'image_list.0.url_default', 'image_list.0.url'],
            'wechat' => ['cover', 'cover_url', 'cdn_url', 'pic_url', 'thumb_url', 'image'],
            default => ['cover_url'],
        };
    }

    private function publishedAtPaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['create_time', 'publish_time'],
            'xiaohongshu' => ['time', 'create_time', 'publish_time'],
            'wechat' => ['publish_time', 'create_time', 'datetime'],
            default => ['published_at'],
        };
    }

    private function metrics(string $platform, array $payload): array
    {
        $map = match ($platform) {
            'douyin' => [
                'likes' => ['statistics.digg_count'],
                'comments' => ['statistics.comment_count'],
                'shares' => ['statistics.share_count'],
                'plays' => ['statistics.play_count'],
            ],
            'xiaohongshu' => [
                'likes' => ['liked_count', 'interact_info.liked_count'],
                'collects' => ['collected_count', 'interact_info.collected_count'],
                'comments' => ['comment_count', 'interact_info.comment_count'],
                'shares' => ['share_count', 'interact_info.share_count'],
            ],
            'wechat' => [
                'reads' => ['read_num', 'read_count'],
                'likes' => ['like_num', 'like_count'],
                'comments' => ['comment_count'],
                'shares' => ['share_count'],
            ],
            default => [],
        };

        $metrics = [];
        foreach ($map as $metric => $paths) {
            $value = $this->value($payload, $paths);
            if (is_numeric($value)) {
                $metrics[$metric] = (int) $value;
            }
        }

        return $metrics;
    }

    private function hashtags(string $platform, array $payload): array
    {
        $value = $this->value($payload, match ($platform) {
            'douyin' => ['text_extra', 'hashtags', 'tags'],
            'xiaohongshu' => ['topics', 'tag_list', 'tags'],
            'wechat' => ['keywords', 'tags'],
            default => ['hashtags', 'tags'],
        });

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn (mixed $item) => is_array($item) ? ($item['name'] ?? $item['hashtag_name'] ?? $item['keyword'] ?? null) : $item,
            $value,
        ), fn (mixed $item) => is_string($item) && trim($item) !== '')));
    }

    private function value(array $payload, array $paths): mixed
    {
        foreach ($paths as $path) {
            $value = data_get($payload, $path);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function date(mixed $value): ?string
    {
        if (is_numeric($value)) {
            return CarbonImmutable::createFromTimestamp((int) $value)->toDateTimeString();
        }

        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
