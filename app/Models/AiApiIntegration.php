<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AiApiIntegration extends Model
{
    public const CATEGORY_CHAT = 'chat';
    public const CATEGORY_VISION = 'vision';
    public const CATEGORY_IMAGE = 'image';
    public const CATEGORY_ASR = 'asr';
    public const CATEGORY_AUDIO = 'audio';
    public const CATEGORY_VIDEO_LOCAL = 'video_local';
    public const CATEGORY_VIDEO_CLOUD = 'video_cloud';
    public const CATEGORY_VIDEO = 'video_cloud';
    public const CATEGORIES = ['chat', 'vision', 'image', 'asr', 'audio', 'voice_clone', 'avatar', 'local_avatar', 'video_local', 'video_cloud', 'social_data'];
    public const LABELS = [
        'chat' => '文本 / Chat / 推理', 'vision' => '图片理解与分析',
        'image' => '图片生成与编辑', 'asr' => '语音识别 ASR', 'audio' => '语音合成 TTS',
        'voice_clone' => '声音克隆', 'avatar' => '数字人视频', 'local_avatar' => '数字人视频（开源自部署）',
        'video_local' => '本地视频生成', 'video_cloud' => '云端视频生成', 'social_data' => '社交平台数据采集',
    ];
    protected $fillable = ['category', 'name', 'provider', 'base_url', 'api_key', 'model',
        'model_label', 'workspace_id', 'endpoint_path', 'enabled', 'is_default', 'notes'];
    protected $hidden = ['api_key'];
    protected $casts = ['api_key' => 'encrypted', 'enabled' => 'boolean', 'is_default' => 'boolean'];

    public static function groupedForAdmin(): array
    {
        $items = self::query()->orderByDesc('is_default')->orderBy('id')->get();
        $groups = [];
        foreach (self::CATEGORIES as $category) {
            $groups[$category] = $items->where('category', $category)->values()
                ->map(fn (self $item) => $item->toAdminArray())->all();
        }
        return $groups;
    }

    public static function defaultFor(string $category, ?string $model = null): ?self
    {
        return self::query()->where('category', $category)->where('enabled', true)
            ->where('is_default', true)->first();
    }

    public static function requireDefault(string $category): self
    {
        $item = self::defaultFor($category);
        if (!$item || trim($item->base_url) === '' || trim($item->model) === ''
            || (!in_array($category, [self::CATEGORY_VIDEO_LOCAL, 'local_avatar'], true) && trim((string) $item->api_key) === '')) {
            throw new RuntimeException((self::LABELS[$category] ?? $category).'尚未配置有效的默认接入。');
        }
        return $item;
    }

    public function makeDefault(): void
    {
        if (!$this->enabled || trim($this->base_url) === '' || trim($this->model) === ''
            || (!in_array($this->category, [self::CATEGORY_VIDEO_LOCAL, 'local_avatar'], true) && trim((string) $this->api_key) === '')) {
            throw new RuntimeException('请先启用并完整填写地址、接口模型 ID 和密钥。');
        }
        DB::transaction(function () {
            self::query()->where('category', $this->category)->lockForUpdate()->get();
            self::query()->where('category', $this->category)->update(['is_default' => false]);
            $this->forceFill(['is_default' => true])->save();
        });
    }

    public function toAdminArray(): array
    {
        return [
            'id' => $this->id, 'category' => $this->category, 'name' => $this->name,
            'provider' => $this->provider, 'base_url' => $this->base_url, 'api_key' => null,
            'api_key_masked' => self::maskSecret((string) $this->api_key),
            'has_api_key' => filled($this->api_key), 'model' => $this->model,
            'model_label' => $this->model_label, 'workspace_id' => $this->workspace_id,
            'endpoint_path' => $this->endpoint_path, 'enabled' => $this->enabled,
            'is_default' => $this->is_default, 'notes' => $this->notes,
        ];
    }

    public function models()
    {
        return $this->hasMany(AiApiIntegrationModel::class, 'integration_id');
    }

    public static function maskSecret(string $secret): string
    {
        return $secret === '' ? '' : '已配置';
    }
}
