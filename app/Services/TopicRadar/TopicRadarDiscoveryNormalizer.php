<?php

namespace App\Services\TopicRadar;

use Carbon\CarbonImmutable;

class TopicRadarDiscoveryNormalizer
{
    public function normalize(string $platform, string $sourceType, array $payload): ?array
    {
        $publishedAt = $this->date($this->value($payload, $this->publishedAtPaths($platform)));
        $identity = $this->identity($platform, $payload, $publishedAt);
        if ($identity === null) {
            return null;
        }
        $hashtags = $this->hashtags($platform, $payload);

        return [
            'platform' => $platform,
            'source_type' => $sourceType,
            'external_id' => $identity['external_id'],
            'identity_hash' => hash('sha256', $identity['value']),
            'url' => $this->value($payload, $this->urlPaths($platform)),
            'title' => $this->value($payload, $this->titlePaths($platform)),
            'summary' => $this->value($payload, $this->summaryPaths($platform)),
            'author_name' => $this->value($payload, $this->authorNamePaths($platform)),
            'author_external_id' => $this->value($payload, $this->authorIdPaths($platform)),
            'cover_url' => $this->value($payload, $this->coverPaths($platform)),
            'published_at' => $publishedAt,
            'metrics' => $this->metrics($platform, $payload),
            'hashtags' => $hashtags,
            'suggested_keywords' => $hashtags,
            'raw' => $payload,
        ];
    }

    private function identity(string $platform, array $payload, ?string $publishedAt): ?array
    {
        $externalId = $this->externalId($platform, $payload);
        if ($externalId !== null) {
            return [
                'external_id' => $externalId,
                'value' => $platform.':'.$externalId,
            ];
        }

        $url = $this->normalizedUrl($this->value($payload, $this->urlPaths($platform)));
        if ($url !== null) {
            return [
                'external_id' => null,
                'value' => $platform.':url:'.$url,
            ];
        }

        $authorId = $this->value($payload, $this->authorIdPaths($platform));
        $title = $this->normalizedTitle($this->value($payload, $this->titlePaths($platform)));
        if ($authorId === null || $publishedAt === null || $title === null) {
            return null;
        }

        return [
            'external_id' => null,
            'value' => $platform.':author:'.mb_strtolower(trim((string) $authorId)).':published:'.$publishedAt.':title:'.$title,
        ];
    }

    private function externalId(string $platform, array $payload): ?string
    {
        if ($platform === 'wechat') {
            $articleId = (string) ($this->value($payload, ['appmsgid', 'app_msg_id', 'msgid', 'aid', 'id']) ?: '');
            $itemIndex = (string) ($this->value($payload, ['itemidx', 'item_idx', 'idx']) ?: '');
            if ($articleId !== '') {
                return $articleId.($itemIndex !== '' ? ':'.$itemIndex : '');
            }
        }

        $externalId = (string) ($this->value($payload, match ($platform) {
            'douyin' => ['aweme_id', 'id'],
            'xiaohongshu' => ['note_id', 'id'],
            default => ['id'],
        }) ?: '');

        return $externalId !== '' ? $externalId : null;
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
            'douyin' => ['desc', 'title', 'text'],
            'xiaohongshu' => ['display_title', 'title', 'desc', 'content'],
            'wechat' => ['title', 'digest', 'summary'],
            default => ['title'],
        };
    }

    private function summaryPaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['desc', 'title', 'text'],
            'xiaohongshu' => ['desc', 'content', 'display_title', 'title', 'text'],
            'wechat' => ['digest', 'summary', 'desc', 'content_text', 'content', 'title'],
            default => ['summary', 'description', 'title'],
        };
    }

    private function authorNamePaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['author.nickname', 'author_name'],
            'xiaohongshu' => ['user.nickname', 'author.nickname', 'author_name'],
            'wechat' => ['author', 'nickname', 'mp_name', 'account_name'],
            default => ['author_name'],
        };
    }

    private function authorIdPaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['author.sec_uid', 'author.uid', 'author_id'],
            'xiaohongshu' => ['user.user_id', 'user.userid', 'author.user_id', 'author_id'],
            'wechat' => ['gh_username', 'gh_id', 'fakeid'],
            default => ['author_external_id'],
        };
    }

    private function coverPaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['video.cover.url_list.0', 'video.origin_cover.url_list.0', 'cover_image_url'],
            'xiaohongshu' => ['cover.url', 'cover', 'image_list.0.url_default', 'image_list.0.url', 'images_list.0.url_size_large', 'images_list.0.url', 'image_url'],
            'wechat' => ['cover', 'cover_url', 'cdn_url', 'pic_url', 'thumb_url', 'image'],
            default => ['cover_url'],
        };
    }

    private function publishedAtPaths(string $platform): array
    {
        return match ($platform) {
            'douyin' => ['create_time', 'publish_time', 'posted_at'],
            'xiaohongshu' => ['time', 'create_time', 'publish_time', 'timestamp', 'posted_at'],
            'wechat' => ['publish_time', 'create_time', 'datetime'],
            default => ['published_at'],
        };
    }

    private function metrics(string $platform, array $payload): array
    {
        $map = match ($platform) {
            'douyin' => [
                'likes' => ['statistics.digg_count', 'like_count'],
                'comments' => ['statistics.comment_count', 'comment_count'],
                'shares' => ['statistics.share_count', 'share_count'],
                'plays' => ['statistics.play_count'],
            ],
            'xiaohongshu' => [
                'likes' => ['liked_count', 'interact_info.liked_count', 'like_count'],
                'collects' => ['collected_count', 'interact_info.collected_count', 'collect_count'],
                'comments' => ['comment_count', 'comments_count', 'interact_info.comment_count'],
                'shares' => ['share_count', 'shared_count', 'interact_info.share_count'],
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

        foreach (data_get($payload, 'metrics', []) as $metric => $value) {
            if (is_string($metric) && ! array_key_exists($metric, $metrics) && is_numeric($value)) {
                $metrics[$metric] = (int) $value;
            }
        }

        return $metrics;
    }

    private function hashtags(string $platform, array $payload): array
    {
        $value = $this->value($payload, match ($platform) {
            'douyin' => ['cha_list', 'text_extra', 'hashtags', 'tags'],
            'xiaohongshu' => ['topics', 'tag_list', 'tags', 'hashtags'],
            'wechat' => ['keywords', 'tags'],
            default => ['hashtags', 'tags'],
        });

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn (mixed $item) => is_array($item) ? ($item['name'] ?? $item['hashtag_name'] ?? $item['cha_name'] ?? $item['keyword'] ?? null) : $item,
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
            return CarbonImmutable::createFromTimestampUTC((int) $value)->toDateTimeString();
        }

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function normalizedUrl(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '' || ! filter_var(trim($value), FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url(trim($value));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        parse_str((string) ($parts['query'] ?? ''), $query);
        foreach (array_keys($query) as $key) {
            if (str_starts_with(strtolower((string) $key), 'utm_')) {
                unset($query[$key]);
            }
        }
        ksort($query);

        $path = '/'.ltrim((string) ($parts['path'] ?? ''), '/');
        $path = $path === '/' ? $path : rtrim($path, '/');
        $port = isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true) ? ':'.$parts['port'] : '';
        $normalized = 'https://'.$host.$port.$path;
        $queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return $queryString === '' ? $normalized : $normalized.'?'.$queryString;
    }

    private function normalizedTitle(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $title = preg_replace('/\s+/', ' ', trim(html_entity_decode(strip_tags($value))));

        return $title === '' ? null : mb_strtolower($title);
    }
}
