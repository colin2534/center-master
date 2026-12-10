<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiApiIntegration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ApiIntegrationController extends AdminBaseController
{
    public function index(): JsonResponse
    {
        return $this->Success([
            'categories' => collect(AiApiIntegration::LABELS)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'groups' => AiApiIntegration::groupedForAdmin(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $item = DB::transaction(function () use ($request) {
            $data = $this->validatedData($request);
            $default = (bool) ($data['is_default'] ?? false);
            $data['is_default'] = false;
            $item = AiApiIntegration::create($data);
            if ($default) $this->chooseDefault($item);
            return $item;
        });
        return Controller::JsonResponse(self::ResponseStatus_SUCCESS, '', $this->result($item), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $item = DB::transaction(function () use ($request, $id) {
            $item = AiApiIntegration::query()->lockForUpdate()->findOrFail($id);
            $data = $this->validatedData($request, true);
            if (blank($data['api_key'] ?? null)) unset($data['api_key']);
            if ($item->is_default && ((isset($data['enabled']) && !$data['enabled'])
                || (isset($data['category']) && $data['category'] !== $item->category))) {
                throw ValidationException::withMessages(['enabled' => '请先设置同类其他接入为默认，再停用或移动当前默认。']);
            }
            $default = (bool) ($data['is_default'] ?? $item->is_default);
            unset($data['is_default']);
            $item->fill($data)->save();
            if ($default) $this->chooseDefault($item);
            return $item;
        });
        return $this->Success($this->result($item));
    }

    public function setDefault(int $id): JsonResponse
    {
        $item = AiApiIntegration::findOrFail($id);
        $this->chooseDefault($item);
        return $this->Success($this->result($item));
    }

    public function destroy(int $id): JsonResponse
    {
        $item = AiApiIntegration::findOrFail($id);
        if ($item->is_default) throw ValidationException::withMessages(['default' => '请先选择同类其他默认接入。']);
        $item->delete();
        return $this->Success(['groups' => AiApiIntegration::groupedForAdmin()]);
    }

    private function chooseDefault(AiApiIntegration $item): void
    {
        try { $item->makeDefault(); }
        catch (\RuntimeException $e) { throw ValidationException::withMessages(['default' => $e->getMessage()]); }
    }
    private function result(AiApiIntegration $item): array
    {
        return ['integration' => $item->fresh()->toAdminArray(), 'groups' => AiApiIntegration::groupedForAdmin()];
    }
    private function validatedData(Request $request, bool $updating = false): array
    {
        $required = $updating ? 'sometimes' : 'required';
        return $request->validate([
            'category' => [$required, Rule::in(AiApiIntegration::CATEGORIES)],
            'name' => [$required, 'string', 'max:80'],
            'provider' => [$required, Rule::in(['apifan', 'openai_compatible', 'deepseek', 'minimax', 'toapis', 'aliyun', 'fish_audio', 'h3_comfy', 'fenglang', 'runninghub', 'everyinfra'])],
            'base_url' => [$required, 'url:http,https', 'max:500'],
            'api_key' => ['nullable', 'string', 'max:2000'],
            'model' => [$required, 'string', 'max:160', 'not_regex:/[\x00-\x1F\x7F]/'],
            'model_label' => ['nullable', 'string', 'max:160'],
            'workspace_id' => ['nullable', 'string', 'max:160'],
            'endpoint_path' => ['nullable', 'string', 'max:240'],
            'enabled' => ['sometimes', 'boolean'], 'is_default' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
