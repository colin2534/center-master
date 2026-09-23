<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AiApiIntegrationModel extends Model
{
    protected $fillable = ['integration_id', 'model', 'upstream_model', 'enabled', 'is_default'];
    protected $casts = ['enabled' => 'boolean', 'is_default' => 'boolean'];

    public function integration()
    {
        return $this->belongsTo(AiApiIntegration::class, 'integration_id');
    }

    public function makeDefault(): void
    {
        if (! $this->enabled || ! $this->integration?->enabled) {
            throw new \RuntimeException('停用的模型服务不能设为默认。');
        }
        DB::transaction(function () {
            self::query()->where('model', $this->model)->where('id', '!=', $this->id)
                ->update(['is_default' => false]);
            $this->forceFill(['is_default' => true])->save();
            AiGatewayModelPolicy::query()->updateOrCreate(
                ['model' => $this->model],
                ['provider' => $this->integration->provider, 'upstream_model' => $this->upstream_model,
                    'type' => $this->integration->category, 'enabled' => true]
            );
        });
    }
}
