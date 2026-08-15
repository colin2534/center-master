<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AiApiIntegration extends Model
{
    public const CATEGORY_CHAT = 'chat';
    public const CATEGORY_IMAGE = 'image';
    public const CATEGORY_VIDEO = 'video';
    public const CATEGORY_AUDIO = 'audio';

    public const CATEGORIES = [
        self::CATEGORY_CHAT,
        self::CATEGORY_IMAGE,
        self::CATEGORY_VIDEO,
        self::CATEGORY_AUDIO,
    ];

    protected $fillable = [
        'category',
        'name',
        'provider',
        'base_url',
        'api_key',
        'model',
        'endpoint_path',
        'enabled',
        'is_default',
        'notes',
    ];

    protected $casts = [
        'api_key' => 'encrypted',
        'enabled' => 'boolean',
        'is_default' => 'boolean',
    ];

    public static function ensureDefaults(): void
    {
        if (!Schema::hasTable('ai_api_integrations')) {
            return;
        }

        foreach (self::defaultDefinitions() as $definition) {
            $category = (string) $definition['category'];

            if (!self::query()->where('category', $category)->exists()) {
                self::query()->create($definition + ['is_default' => true, 'enabled' => true]);
                continue;
            }

            if (!self::query()->where('category', $category)->where('is_default', true)->exists()) {
                $candidate = self::query()
                    ->where('category', $category)
                    ->where('enabled', true)
                    ->oldest()
                    ->first();

                if ($candidate) {
                    $candidate->forceFill(['is_default' => true])->save();
                }
            }
        }
    }

    public static function groupedForAdmin(): array
    {
        self::ensureDefaults();

        $items = self::query()
            ->orderBy('category')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        $groups = [];
        foreach (self::CATEGORIES as $category) {
            $groups[$category] = $items
                ->where('category', $category)
                ->values()
                ->map(fn (self $integration) => $integration->toAdminArray())
                ->all();
        }

        return $groups;
    }

    public static function defaultFor(string $category): ?self
    {
        self::ensureDefaults();

        return self::query()
            ->where('category', $category)
            ->where('is_default', true)
            ->where('enabled', true)
            ->first();
    }

    public function makeDefault(): void
    {
        if (!$this->enabled) {
            throw new \RuntimeException('Disabled integrations cannot be set as default.');
        }

        DB::transaction(function () {
            self::query()
                ->where('category', $this->category)
                ->where('id', '!=', $this->id)
                ->update(['is_default' => false]);

            $this->forceFill(['is_default' => true])->save();
        });
    }

    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category,
            'name' => $this->name,
            'provider' => $this->provider,
            'base_url' => $this->base_url,
            'api_key' => null,
            'api_key_masked' => self::maskSecret((string) ($this->api_key ?? '')),
            'model' => $this->model,
            'endpoint_path' => $this->endpoint_path,
            'enabled' => (bool) $this->enabled,
            'is_default' => (bool) $this->is_default,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->format(DATE_W3C),
            'updated_at' => $this->updated_at?->format(DATE_W3C),
        ];
    }

    public static function maskSecret(string $secret): string
    {
        $secret = trim($secret);
        if ($secret === '') {
            return '';
        }

        if (mb_strlen($secret) <= 8) {
            return str_repeat('*', mb_strlen($secret));
        }

        return mb_substr($secret, 0, 4).'...'.mb_substr($secret, -4);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function defaultDefinitions(): array
    {
        $yunwuBaseUrl = rtrim((string) config('ai_gateway.yunwu_base_url', 'https://yunwu.ai/v1'), '/');
        $yunwuApiKey = (string) config('ai_gateway.yunwu_api_key', '');
        $openluxImageBaseUrl = rtrim((string) config('ai_gateway.openlux_image_base_url', 'https://api.openlux.ai/v1'), '/');
        $openluxImageApiKey = (string) config('ai_gateway.openlux_image_api_key', '');

        return [
            [
                'category' => self::CATEGORY_CHAT,
                'name' => 'Yunwu Chat',
                'provider' => 'yunwu',
                'base_url' => $yunwuBaseUrl,
                'api_key' => $yunwuApiKey,
                'model' => (string) config('ai_gateway.default_chat_model', 'gpt-5.5'),
                'endpoint_path' => '/chat/completions',
                'notes' => 'Default chat/text upstream.',
            ],
            [
                'category' => self::CATEGORY_IMAGE,
                'name' => 'OpenLux GPT Image 2',
                'provider' => 'openlux',
                'base_url' => $openluxImageBaseUrl,
                'api_key' => $openluxImageApiKey,
                'model' => (string) config('ai_gateway.default_image_model', 'gpt-image-2'),
                'endpoint_path' => '/images/generations',
                'notes' => 'Default image upstream.',
            ],
            [
                'category' => self::CATEGORY_VIDEO,
                'name' => 'Yunwu HappyHorse 1.1',
                'provider' => 'yunwu',
                'base_url' => $yunwuBaseUrl,
                'api_key' => $yunwuApiKey,
                'model' => (string) config('ai_gateway.default_video_model', 'happyhorse-1.1-r2v'),
                'endpoint_path' => '/video/generations',
                'notes' => 'Default video upstream.',
            ],
            [
                'category' => self::CATEGORY_AUDIO,
                'name' => 'Fish Audio TTS',
                'provider' => 'fish_audio',
                'base_url' => rtrim((string) config('voice_clone.base_url', 'https://api.fish.audio'), '/'),
                'api_key' => (string) config('voice_clone.api_key', ''),
                'model' => (string) config('voice_clone.tts_model', 's2-pro'),
                'endpoint_path' => (string) config('voice_clone.tts_path', '/v1/tts'),
                'notes' => 'Default voice clone and TTS upstream.',
            ],
        ];
    }
}
