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
            $model = (string) $definition['model'];
            $provider = (string) $definition['provider'];
            if (!self::query()->where('category', $category)->where('provider', $provider)->where('model', $model)->exists()) {
                self::query()->create($definition + ['is_default' => true, 'enabled' => true]);
            }

            if (!self::query()->where('category', $category)->where('model', $model)->where('is_default', true)->exists()) {
                $candidate = self::query()
                    ->where('category', $category)
                    ->where('model', $model)
                    ->where('enabled', true)
                    ->oldest()
                    ->first();

                if ($candidate) {
                    $candidate->forceFill(['is_default' => true])->save();
                }
            }

            if (Schema::hasTable('ai_api_integration_models')) {
                $integration = self::query()->where('category', $category)->where('provider', $provider)->where('model', $model)->first();
                if ($integration) {
                    AiApiIntegrationModel::query()->firstOrCreate(
                        ['integration_id' => $integration->id, 'model' => $model],
                        ['upstream_model' => $model, 'enabled' => true, 'is_default' => false]
                    );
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
            ->get()
            ->filter(fn (self $item): bool => in_array($item->provider.'|'.$item->model, [
                'openlux|gpt-5.6-sol', 'deepseek|deepseek-chat', 'minimax|MiniMax-M2.7',
                'toapis|gpt-image-2', 'youkou|gpt-image-2',
                'h3_comfy|minimax-h3-comfy', 'youkou|seedance2.0特惠版',
                'youkou|hailuo-h3-cankaosheng-fast', 'youkou|hailuo-h3-cankaosheng-night',
                'fish_audio|s2-pro',
            ], true));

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

    public static function defaultFor(string $category, ?string $model = null): ?self
    {
        self::ensureDefaults();

        if (filled($model) && Schema::hasTable('ai_api_integration_models')) {
            $default = self::query()->where('category', $category)->where('enabled', true)
                ->whereHas('models', fn ($query) => $query->where('model', $model)
                    ->where('enabled', true)->where('is_default', true))->first();
            if ($default) return $default;

            return self::query()->where('category', $category)->where('enabled', true)
                ->whereHas('models', fn ($query) => $query->where('model', $model)->where('enabled', true))
                ->orderBy('id')->first();
        }

        $query = self::query()
            ->where('category', $category)
            ->where('is_default', true)
            ->where('enabled', true);
        if (filled($model)) $query->where('model', $model);

        return $query->orderBy('id')->first();
    }

    public function makeDefault(): void
    {
        if (!$this->enabled) {
            throw new \RuntimeException('Disabled integrations cannot be set as default.');
        }

        DB::transaction(function () {
            self::query()
                ->where('category', $this->category)
                ->where('model', $this->model)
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
            'models' => Schema::hasTable('ai_api_integration_models')
                ? $this->models()->where('enabled', true)->orderBy('model')->get()->map(fn ($item) => [
                    'id' => $item->id,
                    'model' => $item->model,
                    'upstream_model' => $item->upstream_model,
                    'enabled' => (bool) $item->enabled,
                    'is_default' => (bool) $item->is_default,
                ])->all()
                : [],
            'endpoint_path' => $this->endpoint_path,
            'enabled' => (bool) $this->enabled,
            'is_default' => (bool) $this->is_default,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->format(DATE_W3C),
            'updated_at' => $this->updated_at?->format(DATE_W3C),
        ];
    }

    public function models()
    {
        return $this->hasMany(AiApiIntegrationModel::class, 'integration_id');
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
        $openluxBaseUrl = rtrim((string) config('ai_gateway.yunwu_base_url', 'https://api.openlux.ai/v1'), '/');
        $openluxApiKey = (string) config('ai_gateway.yunwu_api_key', '');
        $youkouBaseUrl = rtrim((string) config('ai_gateway.youkou_base_url', 'https://youkou.cc/v1'), '/');
        $youkouApiKey = (string) config('ai_gateway.youkou_api_key', '');

        return [
            [
                'category' => self::CATEGORY_CHAT,
                'name' => 'OpenLux Chat',
                'provider' => 'openlux',
                'base_url' => $openluxBaseUrl,
                'api_key' => $openluxApiKey,
                'model' => 'gpt-5.6-sol',
                'endpoint_path' => '/chat/completions',
                'notes' => 'Default chat/text upstream.',
            ],
            [
                'category' => self::CATEGORY_CHAT, 'name' => 'DeepSeek 官方', 'provider' => 'deepseek',
                'base_url' => (string) config('ai_gateway.deepseek_base_url'), 'api_key' => (string) config('ai_gateway.deepseek_api_key'),
                'model' => 'deepseek-chat', 'endpoint_path' => '/chat/completions', 'notes' => '文本备选。',
            ],
            [
                'category' => self::CATEGORY_CHAT, 'name' => 'MiniMax 官方', 'provider' => 'minimax',
                'base_url' => (string) config('ai_gateway.minimax_base_url'), 'api_key' => (string) config('ai_gateway.minimax_api_key'),
                'model' => 'MiniMax-M2.7', 'endpoint_path' => '/chat/completions', 'notes' => '文本备选。',
            ],
            [
                'category' => self::CATEGORY_IMAGE,
                'name' => 'ToAPIs GPT Image 2', 'provider' => 'toapis',
                'base_url' => (string) config('ai_gateway.toapis_base_url'), 'api_key' => (string) config('ai_gateway.toapis_api_key'),
                'model' => 'gpt-image-2',
                'endpoint_path' => '/images/generations',
                'notes' => '默认图片线路。',
            ],
            [
                'category' => self::CATEGORY_IMAGE, 'name' => 'Youkou GPT Image 2', 'provider' => 'youkou',
                'base_url' => $youkouBaseUrl, 'api_key' => $youkouApiKey, 'model' => 'gpt-image-2',
                'endpoint_path' => '/images/generations', 'notes' => 'GPT Image 2 备选线路。', 'is_default' => false,
            ],
            [
                'category' => self::CATEGORY_VIDEO,
                'name' => '本地 MiniMax H3 多参考', 'provider' => 'h3_comfy',
                'base_url' => (string) config('services.h3_comfy.base_url'), 'api_key' => '',
                'model' => 'minimax-h3-comfy', 'endpoint_path' => '/prompt', 'notes' => '0.3MP 抽卡。',
            ],
            [
                'category' => self::CATEGORY_VIDEO, 'name' => 'Youkou Seedance 2.0 特惠', 'provider' => 'youkou',
                'base_url' => $youkouBaseUrl, 'api_key' => $youkouApiKey, 'model' => 'seedance2.0特惠版',
                'endpoint_path' => '/videos', 'notes' => '云端成片测试。',
            ],
            [
                'category' => self::CATEGORY_VIDEO, 'name' => 'Youkou 海螺 H3 快速', 'provider' => 'youkou',
                'base_url' => $youkouBaseUrl, 'api_key' => $youkouApiKey, 'model' => 'hailuo-h3-cankaosheng-fast',
                'endpoint_path' => '/videos', 'notes' => '云端多参考成片。',
            ],
            [
                'category' => self::CATEGORY_VIDEO, 'name' => 'Youkou 海螺 H3 凌晨半价', 'provider' => 'youkou',
                'base_url' => $youkouBaseUrl, 'api_key' => $youkouApiKey, 'model' => 'hailuo-h3-cankaosheng-night',
                'endpoint_path' => '/videos', 'notes' => '仅凌晨可提交。',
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
