<?php

namespace App\Services\TopicRadar;

use App\Models\ContentMaterial;
use App\Models\ContentSource;
use App\Models\ContentTrendEntry;
use App\Models\TopicRadarRule;
use App\Services\ContentSources\MooreWechatContentSourceService;
use App\Services\ContentSources\TikHubContentSourceService;
use Throwable;

class StoredTopicRadarDiscoveryProvider
{
    /** @var array<int, array<string, mixed>> */
    private array $diagnostics = [];

    public function __construct(
        private readonly TopicRadarDiscoveryNormalizer $normalizer,
        private readonly MooreWechatContentSourceService $mooreWechat,
        private readonly TikHubContentSourceService $tikHub,
    ) {}

    /**
     * @return array{discoveries: array<int, array<string, mixed>>, diagnostics: array<int, array<string, mixed>>}
     */
    public function discover(TopicRadarRule $rule): array
    {
        $this->diagnostics = [];

        return [
            'discoveries' => array_values(array_merge($this->hotLists($rule), $this->trackedSources($rule))),
            'diagnostics' => $this->diagnostics,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function hotLists(TopicRadarRule $rule): array
    {
        return ContentTrendEntry::query()
            ->with('topic:id,canonical_key,title')
            ->whereHas('snapshot', fn ($query) => $query->where('status', 'completed'))
            ->where('captured_at', '>=', now()->subDays($rule->lookback_days))
            ->latest('captured_at')
            ->limit(300)
            ->get()
            ->map(fn (ContentTrendEntry $entry) => $this->normalizer->normalize(
                $entry->platform,
                'hot_list',
                $this->hotListPayload($entry),
            ))
            ->filter()
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function trackedSources(TopicRadarRule $rule): array
    {
        $sources = ContentSource::query()
            ->where('user_id', $rule->user_id)
            ->where('source_type', 'account')
            ->where('enabled', true)
            ->get();

        foreach ($sources->filter(fn (ContentSource $source) => $this->syncIsDue($source)) as $source) {
            try {
                $this->sync($source);
            } catch (Throwable $exception) {
                $this->diagnostics[] = [
                    'source' => 'tracked_account',
                    'content_source_id' => $source->id,
                    'message' => $exception->getMessage(),
                ];
            }
        }

        return ContentMaterial::query()
            ->where('user_id', $rule->user_id)
            ->whereIn('content_source_id', $sources->pluck('id'))
            ->where('status', 'library')
            ->where(function ($query) use ($rule) {
                $cutoff = now()->subDays($rule->lookback_days);
                $query->where('published_at', '>=', $cutoff)
                    ->orWhere('first_collected_at', '>=', $cutoff)
                    ->orWhere('created_at', '>=', $cutoff);
            })
            ->latest('published_at')
            ->limit(300)
            ->get()
            ->map(fn (ContentMaterial $material) => $this->normalizer->normalize(
                $material->source_platform,
                'tracked_account',
                $this->materialPayload($material),
            ))
            ->filter()
            ->values()
            ->all();
    }

    private function syncIsDue(ContentSource $source): bool
    {
        return match ($source->sync_frequency) {
            'daily' => $source->last_synced_at === null || $source->last_synced_at->lte(now()->subDay()),
            'weekly' => $source->last_synced_at === null || $source->last_synced_at->lte(now()->subWeek()),
            default => false,
        };
    }

    private function sync(ContentSource $source): void
    {
        if ($source->platform === 'wechat') {
            $this->mooreWechat->sync($source);

            return;
        }

        $this->tikHub->sync($source);
    }

    /** @return array<string, mixed> */
    private function hotListPayload(ContentTrendEntry $entry): array
    {
        return [
            'id' => $entry->external_id ?: 'trend:'.$entry->content_trend_topic_id.':'.$entry->platform,
            'appmsgid' => $entry->platform === 'wechat' ? $entry->external_id : null,
            'title' => $entry->title,
            'desc' => $entry->summary,
            'digest' => $entry->summary,
            'summary' => $entry->summary,
            'url' => $entry->url,
            'publish_time' => $entry->captured_at?->toDateTimeString(),
            'keywords' => $entry->keywords ?: $entry->topic?->keywords ?: [],
            'tags' => $entry->keywords ?: $entry->topic?->keywords ?: [],
            'raw' => [
                'content_trend_entry_id' => $entry->id,
                'content_trend_topic_id' => $entry->content_trend_topic_id,
                'rank' => $entry->rank,
                'rank_delta' => $entry->rank_delta,
                'heat_value' => $entry->heat_value,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function materialPayload(ContentMaterial $material): array
    {
        return [
            'id' => $material->external_id,
            'appmsgid' => $material->source_platform === 'wechat' ? $material->external_id : null,
            'title' => $material->title,
            'desc' => $material->original_text ?: $material->transcript,
            'digest' => $material->original_text ?: $material->transcript,
            'summary' => $material->original_text ?: $material->transcript,
            'content' => $material->original_text ?: $material->transcript,
            'url' => $material->source_url,
            'author' => $material->author_name,
            'author_name' => $material->author_name,
            'gh_username' => $material->author_external_id,
            'author_external_id' => $material->author_external_id,
            'cover_url' => $material->cover_url,
            'publish_time' => $material->published_at?->toDateTimeString(),
            'metrics' => $material->metrics ?: [],
            'keywords' => $material->hashtags ?: [],
            'tags' => $material->tags ?: $material->hashtags ?: [],
            'raw' => [
                'content_material_id' => $material->id,
                'source_payload' => $material->source_payload,
            ],
        ];
    }
}
