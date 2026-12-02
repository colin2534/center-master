<?php

namespace App\Services\AiGateway;

use App\Models\AiApiIntegration;
use App\Models\AiApiIntegrationModel;
use App\Models\AiGatewayModelPolicy;
use App\Models\AiVideoTaskRoute;
use App\Models\CreativeCanvas;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InitializeUnifiedAiIntegrations
{
    public function run(array $secrets): array
    {
        foreach (['apifan', 'aliyun', 'fenglang'] as $provider) {
            if (blank($secrets[$provider] ?? null) && !AiApiIntegration::where('provider', $provider)->exists()) {
                throw new RuntimeException('缺少 '.$provider.' 初始化密钥。');
            }
        }
        return DB::transaction(function () use ($secrets) {
            $previous = AiApiIntegration::all();
            $definitions = [
                ['chat', 'APIFAN', 'apifan', 'https://api.apikey.fan/v1', 'gpt-6.1-sol', '/chat/completions', true],
                ['chat', 'DeepSeek 官方（预留）', 'deepseek', 'https://api.deepseek.com/v1', 'deepseek-chat', '/chat/completions', false],
                ['chat', 'MiniMax 官方（预留）', 'minimax', 'https://api.minimaxi.com/v1', 'MiniMax-M2.7', '/chat/completions', false],
                ['vision', 'APIFAN', 'apifan', 'https://api.apikey.fan/v1', 'gpt-6.1-sol', '/chat/completions', true],
                ['image', 'ToAPIs', 'toapis', (string) config('ai_gateway.toapis_base_url'), 'gpt-image-2', '/images/generations', true],
                ['asr', '阿里云百炼', 'aliyun', 'https://llm-n0uc9in86ojrhl79.cn-beijing.maas.aliyuncs.com/compatible-mode/v1', 'qwen-audio-3.1-asr-flash', '/chat/completions', true],
                ['audio', 'Fish Audio', 'fish_audio', (string) config('voice_clone.base_url', 'https://api.fish.audio'), 's2-pro', '/v1/tts', true],
                ['video_local', '本机 ComfyUI H3', 'h3_comfy', (string) config('services.h3_comfy.base_url', 'http://127.0.0.1:8188'), 'minimax-h3-comfy', '/prompt', true],
                ['video_cloud', '丰浪 Seedance 2.5', 'fenglang', 'https://fenglang.cloud/open/v1', 'seedance-2.5', '/videos', true],
            ];
            // Retain only task-specific encrypted routes, not a second active provider catalog.
            foreach (CreativeCanvas::cursor() as $canvas) {
                foreach ((array) data_get($canvas->graph, 'nodes', []) as $node) {
                    $data = (array) ($node['data'] ?? []);
                    foreach (array_merge([$data], (array) ($data['taskHistory'] ?? [])) as $task) {
                        $taskId = (string) ($task['taskId'] ?? '');
                        if ($taskId === '') continue;
                        $provider = collect(['h3_comfy', 'youkou', 'toapis', 'apiz', 'yunwu', 'fenglang'])
                            ->first(fn ($p) => str_starts_with($taskId, $p.'_'));
                        if (!$provider) continue;
                        $old = $previous->firstWhere('provider', $provider);
                        if (!$old) continue;
                        $model = (string) ($task['submittedModel'] ?? $data['submittedModel'] ?? $data['model'] ?? $old->model);
                        $route = ['provider' => $provider, 'model' => $model, 'base_url' => $old->base_url, 'api_key' => (string) $old->api_key];
                        $route += match ($provider) {
                            'h3_comfy' => ['auth_type' => filled($old->api_key) ? 'bearer' : 'none', 'query_path' => '/history/{task_id}'],
                            'youkou' => ['submit_path' => '/videos', 'query_path' => '/videos/{task_id}', 'status_path' => 'status', 'task_id_path' => 'id', 'video_url_path' => 'video_url'],
                            'toapis' => ['submit_path' => '/videos/generations', 'query_path' => '/videos/generations/{task_id}', 'task_id_path' => 'id', 'video_url_path' => 'result.data.0.url'],
                            'apiz' => ['submit_path' => '/api/v3/tasks/create', 'query_path' => '/api/v3/tasks/query', 'task_id_path' => 'task_id', 'video_url_path' => 'result.video_url'],
                            default => [],
                        };
                        AiVideoTaskRoute::firstOrCreate(['user_id' => $canvas->user_id, 'task_id' => $taskId],
                            ['config' => app(\App\Services\VideoGeneration\WorkbenchVideoModelAdapter::class)->normalizeConfig($route, $model)]);
                    }
                }
            }
            $keep = [];
            foreach ($definitions as [$category, $name, $provider, $base, $model, $path, $enabled]) {
                $old = $previous->first(fn ($item) => $item->category === $category && $item->provider === $provider)
                    ?: $previous->firstWhere('provider', $provider);
                $key = $secrets[$provider] ?? $old?->api_key ?? match ($provider) {
                    'toapis' => config('ai_gateway.toapis_api_key'), 'fish_audio' => config('voice_clone.api_key'),
                    'deepseek' => config('ai_gateway.deepseek_api_key'), 'minimax' => config('ai_gateway.minimax_api_key'),
                    'h3_comfy' => config('services.h3_comfy.token'), default => '',
                };
                if ($category === 'video_local' && filled(config('services.h3_pipeline.base_url')) && !$old) {
                    $base = config('services.h3_pipeline.base_url');
                    $path = '/v1/video/reference-generations';
                    $key = config('services.h3_pipeline.token', '');
                }
                $item = AiApiIntegration::updateOrCreate(['category' => $category, 'provider' => $provider], [
                    'name' => $name, 'base_url' => $old?->base_url ?: $base, 'api_key' => (string) $key,
                    'model' => $model, 'model_label' => $model, 'endpoint_path' => $path,
                    'workspace_id' => $category === 'asr' ? 'llm-n0uc9in86ojrhl79' : null,
                    'enabled' => $enabled, 'is_default' => $enabled,
                ]);
                if ($enabled && $category !== 'video_local' && blank($key)) throw new RuntimeException($name.'原有密钥缺失，已回滚。');
                $keep[] = $item->id;
            }
            AiApiIntegrationModel::query()->delete();
            AiApiIntegration::whereNotIn('id', $keep)->delete();
            // Keep historical pricing rows for audit/billing references, but remove them from active selection.
            AiGatewayModelPolicy::query()->update(['enabled' => false]);
            foreach (AiCategoryCatalog::models() as $item) {
                if (!in_array($item['type'], ['chat', 'image'], true)) continue;
                $policy = AiGatewayModelPolicy::firstOrNew(['model' => $item['model']]);
                $policy->fill(['provider' => $item['provider'], 'upstream_model' => $item['model'], 'type' => $item['type'], 'enabled' => true]);
                if (!$policy->exists) $policy->fill([
                    'input_token_price' => config('ai_gateway.default_chat_input_token_price', 5),
                    'output_token_price' => config('ai_gateway.default_chat_output_token_price', 30),
                    'cached_input_token_price' => config('ai_gateway.default_chat_cached_input_token_price', .5),
                    'token_price_unit' => 1000000, 'image_price' => $item['type'] === 'image' ? config('ai_gateway.default_image_cost', .3) : 0,
                    'request_price' => 0, 'billing_multiplier' => $item['type'] === 'image' ? 1 : 2,
                ]);
                $policy->save();
            }
            return ['providers' => count($keep), 'categories' => 7, 'retired_catalog_entries' => $previous->count()];
        });
    }
}
