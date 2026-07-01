<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiApiIntegration;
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

        $integration = AiApiIntegration::query()->create($validated + [
            'enabled' => (bool) ($validated['enabled'] ?? true),
            'is_default' => false,
        ]);

        $hasDefault = AiApiIntegration::query()
            ->where('category', $integration->category)
            ->where('is_default', true)
            ->exists();

        if ($makeDefault || !$hasDefault) {
            $integration->makeDefault();
        }

        return Controller::JsonResponse(self::ResponseStatus_SUCCESS, '', [
            'integration' => $integration->fresh()->toAdminArray(),
            'groups' => AiApiIntegration::groupedForAdmin(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $integration = AiApiIntegration::query()->findOrFail($id);
        $validated = $this->validatedData($request, updating: true);
        $makeDefault = (bool) ($validated['is_default'] ?? false);
        unset($validated['is_default']);

        if (!array_key_exists('api_key', $validated) || trim((string) $validated['api_key']) === '') {
            unset($validated['api_key']);
        }

        if ($integration->is_default && array_key_exists('enabled', $validated) && !$validated['enabled']) {
            return Controller::JsonResponse(self::ResponseStatus_FAIL, '默认接入不能停用，请先设置同类其他接入为默认。', null, 422);
        }

        $integration->fill($validated)->save();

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

    public function destroy(int $id): JsonResponse
    {
        $integration = AiApiIntegration::query()->findOrFail($id);
        if ($integration->is_default) {
            return Controller::JsonResponse(self::ResponseStatus_FAIL, '默认接入不能删除，请先设置同类其他接入为默认。', null, 422);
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
        ]);
    }

    private function categories(): array
    {
        return [
            ['value' => AiApiIntegration::CATEGORY_CHAT, 'label' => 'Chat / 文本'],
            ['value' => AiApiIntegration::CATEGORY_IMAGE, 'label' => '图像'],
            ['value' => AiApiIntegration::CATEGORY_VIDEO, 'label' => '视频'],
            ['value' => AiApiIntegration::CATEGORY_AUDIO, 'label' => '音频'],
        ];
    }
}
