<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ai_api_integration_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained('ai_api_integrations')->cascadeOnDelete();
            $table->string('model', 160)->index();
            $table->string('upstream_model', 160);
            $table->boolean('enabled')->default(true)->index();
            $table->boolean('is_default')->default(false)->index();
            $table->timestamps();
            $table->unique(['integration_id', 'model']);
            $table->index(['model', 'is_default'], 'integration_models_default_idx');
        });

        DB::table('ai_api_integrations')->orderBy('id')->each(function ($integration) {
            DB::table('ai_api_integration_models')->insert([
                'integration_id' => $integration->id,
                'model' => $integration->model,
                'upstream_model' => $integration->model,
                'enabled' => $integration->enabled,
                'is_default' => $integration->is_default,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_api_integration_models');
    }
};
