<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiApiIntegration;
use App\Models\AiApiIntegrationModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApiIntegrationController extends AdminBaseController
{
    public function index(): JsonResponse
    {
        return $this->Success([
            'categories' => $this->categories(),
            'groups' => AiApiIntegration::groupedForAdmin(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatedData($request);
        $makeDefault = (bool) ($validated['is_default'] ?? false);
        unset($validated['is_default']);

        $models = $validated['models'] ?? [];
        unset($validated['models']);
        if ($models) $validated['model'] = $models[0]['model'];
        $integration = AiApiIntegration::query()->create($validated + [
            'enabled' => (bool) ($validated['enabled'] ?? true),
            'is_default' => false,
        ]);

        $hasDefault = AiApiIntegration::query()
            ->where('category', $integration->category)
            ->where('model', $integration->model)
            ->where('is_default', true)
            ->exists();

        if ($makeDefault || !$hasDefault) {
            $integration->makeDefault();
        }
        $this->syncModels($integration, $models);

        return Controller::JsonResponse(self::ResponseStatus_SUCCESS, '', [
            'integration' => $integration->fresh()->toAdminArray(),
            'groups' => AiApiIntegration::groupedForAdmin(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $integration = AiApiIntegration::query()->findOrFail($id);
        $validated = $this->validatedData($request, updating: true);
        $models = $validated['models'] ?? null;
        unset($validated['models']);
        if (is_array($models) && $models) $validated['model'] = $models[0]['model'];
        $makeDefault = (bool) ($validated['is_default'] ?? false);
        unset($validated['is_default']);

        if (!array_key_exists('api_key', $validated) || trim((string) $validated['api_key']) === '') {
            unset($validated['api_key']);
        }

        if ($integration->is_default && array_key_exists('enabled', $validated) && !$validated['enabled']) {
            return Controller::JsonResponse(self::ResponseStatus_FAIL, '默认接入不能停用，请先设置同类其他接入为默认。', null, 422);
        }

        $integration->fill($validated)->save();
        if (is_array($models)) $this->syncModels($integration, $models);

        if ($makeDefault) {
            try {
                $integration->fresh()->makeDefault();
            } catch (\RuntimeException $e) {
                return Controller::JsonResponse(self::ResponseStatus_FAIL, $e->getMessage(), null, 422);
            }
        }

        return $this->Success([
            'integration' => $integration->fresh()->toAdminArray(),
            'groups' => AiApiIntegration::groupedForAdmin(),
        ]);
    }

    public function setDefault(int $id): JsonResponse
    {
        $integration = AiApiIntegration::query()->findOrFail($id);

        try {
            $integration->makeDefault();
        } catch (\RuntimeException $e) {
            return Controller::JsonResponse(self::ResponseStatus_FAIL, $e->getMessage(), null, 422);
        }

        return $this->Success([
            'integration' => $integration->fresh()->toAdminArray(),
            'groups' => AiApiIntegration::groupedForAdmin(),
        ]);
    }

    public function setDefaultModel(int $id): JsonResponse
    {
        $model = AiApiIntegrationModel::query()->with('integration')->findOrFail($id);
        try {
            $model->makeDefault();
        } catch (\RuntimeException $e) {
            return Controller::JsonResponse(self::ResponseStatus_FAIL, $e->getMessage(), null, 422);
        }

        return $this->Success(['groups' => AiApiIntegration::groupedForAdmin()]);
    }

    public function updateModel(Request $request, int $id): JsonResponse
    {
        $model = AiApiIntegrationModel::query()->findOrFail($id);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = (bool) $data['enabled'];
        $changes = ['enabled' => $enabled];
        if (! $enabled) {
            $changes['is_default'] = false;
        }
        $model->forceFill($changes)->save();

        return $this->Success(['groups' => AiApiIntegration::groupedForAdmin()]);
    }

    public function discoverModels(Request $request): JsonResponse
    {
        $data = $request->validate([
            'integration_id' => ['nullable', 'integer', 'exists:ai_api_integrations,id'],
            'base_url' => ['nullable', 'string', 'max:500'],
            'api_key' => ['nullable', 'string', 'max:2000'],
        ]);
        $integration = filled($data['integration_id'] ?? null)
            ? AiApiIntegration::query()->findOrFail((int) $data['integration_id'])
            : null;
        $baseUrl = rtrim(trim((string) ($data['base_url'] ?? $integration?->base_url)), '/');
        $apiKey = trim((string) ($data['api_key'] ?? $integration?->api_key));
        if ($baseUrl === '' || $apiKey === '') {
            return Controller::JsonResponse(self::ResponseStatus_FAIL, '请先填写 Base URL 和 API Key。', null, 422);
        }

        try {
            $response = Http::connectTimeout(15)->timeout(45)->withToken($apiKey)->get($baseUrl.'/models');
            if (! $response->successful()) {
                return Controller::JsonResponse(self::ResponseStatus_FAIL, '读取模型失败：上游返回 HTTP '.$response->status(), null, 422);
            }
            $json = $response->json();
            $rows = is_array($json['data'] ?? null) ? $json['data'] : (is_array($json['models'] ?? null) ? $json['models'] : []);
            $models = collect($rows)->map(function ($item) {
                if (is_string($item)) return $item;
                return is_array($item) ? (string) ($item['id'] ?? $item['model'] ?? $item['name'] ?? '') : '';
            })->map(fn ($model) => trim($model))->filter()->unique()->sort()->values()->all();

            if ($integration) {
                $allowed = collect((array) config('ai_gateway.model_catalog', []))
                    ->filter(fn ($item) => ($item['provider'] ?? null) === $integration->provider)
                    ->flatMap(fn ($item) => array_filter([
                        (string) ($item['model'] ?? ''),
                        (string) ($item['upstream_model'] ?? ''),
                    ]))
                    ->unique();
                if ($allowed->isNotEmpty()) {
                    $models = collect($models)->intersect($allowed)->values()->all();
                }
            }

            return $this->Success(['models' => $models, 'count' => count($models)]);
        } catch (\Throwable $e) {
            return Controller::JsonResponse(self::ResponseStatus_FAIL, '读取模型失败，请检查地址、密钥和网络连接。', null, 422);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        $integration = AiApiIntegration::query()->findOrFail($id);
        if ($integration->is_default || $integration->models()->where('is_default', true)->exists()) {
            return Controller::JsonResponse(self::ResponseStatus_FAIL, '该供应商仍是部分模型的默认通道，请先为这些模型选择其他供应商。', null, 422);
        }

        $integration->delete();

        return $this->Success([
            'groups' => AiApiIntegration::groupedForAdmin(),
        ]);
    }

    private function validatedData(Request $request, bool $updating = false): array
    {
        $required = $updating ? 'sometimes' : 'required';

        return $request->validate([
            'category' => [$required, Rule::in(AiApiIntegration::CATEGORIES)],
            'name' => [$required, 'string', 'max:80'],
            'provider' => [$required, 'string', 'max:60'],
            'base_url' => [$required, 'string', 'max:500'],
            'api_key' => ['nullable', 'string', 'max:2000'],
            'model' => [$required, 'string', 'max:160'],
            'endpoint_path' => ['nullable', 'string', 'max:240'],
            'enabled' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'models' => ['nullable', 'array', 'min:1'],
            'models.*.model' => ['required_with:models', 'string', 'max:160'],
            'models.*.upstream_model' => ['nullable', 'string', 'max:160'],
            'models.*.enabled' => ['nullable', 'boolean'],
            'models.*.is_default' => ['nullable', 'boolean'],
        ]);
    }

    private function syncModels(AiApiIntegration $integration, array $models): void
    {
        DB::transaction(function () use ($integration, $models) {
            $keep = [];
            foreach ($models as $data) {
                $model = trim((string) $data['model']);
                if ($model === '') continue;
                $item = AiApiIntegrationModel::query()->updateOrCreate(
                    ['integration_id' => $integration->id, 'model' => $model],
                    ['upstream_model' => trim((string) ($data['upstream_model'] ?? '')) ?: $model,
                        'enabled' => (bool) ($data['enabled'] ?? true)]
                );
                $keep[] = $item->id;
                if ((bool) ($data['is_default'] ?? false)) $item->makeDefault();
            }
            $integration->models()->whereNotIn('id', $keep)->delete();
        });
    }

    private function categories(): array
    {
        return [
            ['value' => AiApiIntegration::CATEGORY_CHAT, 'label' => 'Chat / 文本'],
            ['value' => AiApiIntegration::CATEGORY_IMAGE, 'label' => '图片'],
            ['value' => AiApiIntegration::CATEGORY_VIDEO, 'label' => '视频'],
            ['value' => AiApiIntegration::CATEGORY_AUDIO, 'label' => '音频'],
        ];
    }
}
