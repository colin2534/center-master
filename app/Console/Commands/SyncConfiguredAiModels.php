<?php

namespace App\Console\Commands;

use App\Models\AiApiIntegration;
use App\Models\AiApiIntegrationModel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class SyncConfiguredAiModels extends Command
{
    protected $signature = 'ai-integrations:sync-configured';
    protected $description = 'Read configured upstream model catalogs and store them for admin selection.';

    public function handle(): int
    {
        $this->repairLegacyKeys();
        $sources = [
            ['id' => 'openlux', 'name' => 'OpenLux', 'base' => config('ai_gateway.openlux_image_base_url'), 'key' => config('ai_gateway.openlux_image_api_key'), 'fallback' => ['gpt-5.5', 'gpt-image-2', 'happyhorse-1.1-r2v']],
            ['id' => 'deepseek', 'name' => 'DeepSeek 官方', 'base' => config('ai_gateway.deepseek_base_url'), 'key' => config('ai_gateway.deepseek_api_key'), 'fallback' => [config('ai_gateway.deepseek_chat_model', 'deepseek-chat')]],
            ['id' => 'minimax', 'name' => 'MiniMax 官方', 'base' => config('ai_gateway.minimax_base_url'), 'key' => config('ai_gateway.minimax_api_key'), 'fallback' => [config('ai_gateway.minimax_chat_model', 'MiniMax-M2.7')]],
            ['id' => 'toapis', 'name' => 'ToAPIs', 'base' => config('ai_gateway.toapis_base_url'), 'key' => config('ai_gateway.toapis_api_key'), 'fallback' => ['gpt-image-2', 'wan2.6-flash', 'MiniMax-H3']],
            ['id' => 'apiz', 'name' => 'APIZ', 'base' => config('ai_gateway.apiz_base_url'), 'key' => config('ai_gateway.apiz_api_key'), 'fallback' => ['wan/v2.6/image-to-video/flash', 'ark/seedance-2.0', 'seedance-lite']],
        ];

        foreach ($sources as $source) {
            if (blank($source['base']) || blank($source['key'])) continue;
            $models = $this->fetchModels((string) $source['base'], (string) $source['key']);
            if ($models === []) $models = array_values(array_filter($source['fallback']));
            $this->storeSource($source, $models);
            $this->info($source['name'].': '.count($models).' models');
        }

        $this->storeSource([
            'id' => 'fish_audio', 'name' => 'Fish Audio', 'base' => config('voice_clone.base_url'),
            'key' => config('voice_clone.api_key'), 'category' => 'audio',
        ], [(string) config('voice_clone.tts_model', 's2-pro')]);

        return self::SUCCESS;
    }

    private function repairLegacyKeys(): void
    {
        DB::table('ai_api_integrations')->select('id', 'api_key')->whereNotNull('api_key')->orderBy('id')->each(function ($row) {
            if (trim((string) $row->api_key) === '') return;
            try {
                Crypt::decryptString((string) $row->api_key);
            } catch (\Throwable) {
                DB::table('ai_api_integrations')->where('id', $row->id)
                    ->update(['api_key' => Crypt::encryptString((string) $row->api_key), 'updated_at' => now()]);
            }
        });
    }

    private function fetchModels(string $baseUrl, string $key): array
    {
        try {
            $response = Http::connectTimeout(15)->timeout(60)->withToken($key)->get(rtrim($baseUrl, '/').'/models');
            if (! $response->successful()) return [];
            $json = $response->json();
            $rows = is_array($json['data'] ?? null) ? $json['data'] : (is_array($json['models'] ?? null) ? $json['models'] : []);
            return collect($rows)->map(fn ($item) => is_string($item) ? $item : (string) ($item['id'] ?? $item['model'] ?? $item['name'] ?? ''))
                ->map(fn ($model) => trim($model))->filter()->unique()->sort()->values()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private function storeSource(array $source, array $models): void
    {
        $grouped = collect($models)->groupBy(fn ($model) => $source['category'] ?? $this->category((string) $model));
        foreach ($grouped as $category => $categoryModels) {
            $integration = AiApiIntegration::query()->updateOrCreate(
                ['provider' => $source['id'], 'category' => $category],
                ['name' => $source['name'].' · '.$this->categoryLabel($category),
                    'base_url' => rtrim((string) $source['base'], '/'), 'api_key' => (string) $source['key'],
                    'model' => (string) $categoryModels->first(), 'endpoint_path' => $this->endpoint($category),
                    'enabled' => true, 'notes' => '由已配置 API 自动同步模型目录。']
            );
            foreach ($categoryModels as $model) {
                AiApiIntegrationModel::query()->firstOrCreate(
                    ['integration_id' => $integration->id, 'model' => $model],
                    ['upstream_model' => $model, 'enabled' => false, 'is_default' => false]
                );
            }
        }
    }

    private function category(string $model): string
    {
        $name = strtolower($model);
        if (preg_match('/(tts|speech|audio|voice|whisper|sound-effect|lipsync|realtime)/', $name)) return 'audio';
        if (preg_match('/(video|seedance|veo|vidu|sora|kling|hailuo|happyhorse|pixverse|i2v|t2v|r2v|wan2\.[567]|wan3|grok-imagine-video)/', $name)) return 'video';
        if (preg_match('/(image|seedream|flux|dall-e|midjourney|mj_|nano.?banana|z-image|qwen-image|imagine-image|ideogram)/', $name)) return 'image';
        return 'chat';
    }

    private function categoryLabel(string $category): string
    {
        return ['chat' => 'Chat / 文本', 'image' => '图片', 'video' => '视频', 'audio' => '音频'][$category] ?? $category;
    }

    private function endpoint(string $category): string
    {
        return ['chat' => '/chat/completions', 'image' => '/images/generations', 'video' => '/video/generations', 'audio' => '/audio/speech'][$category] ?? '';
    }
}
