<?php

namespace App\Services\AiGateway;

use App\Models\AiApiIntegration;

class AiCategoryCatalog
{
    public static function models(): array
    {
        return AiApiIntegration::query()->where('enabled', true)->where('is_default', true)->get()
            ->map(fn ($item) => [
                'model' => $item->model, 'upstream_model' => $item->model,
                'label' => $item->model_label ?: $item->name,
                'provider' => $item->provider, 'category' => $item->category,
                'type' => match ($item->category) {
                    'vision' => 'chat', 'video_local', 'video_cloud' => 'video', default => $item->category,
                },
                'visible' => true, 'enabled' => true, 'default' => true,
            ])->all();
    }
}
