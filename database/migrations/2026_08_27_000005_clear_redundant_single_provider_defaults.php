<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('ai_api_integration_models')) return;
        $singleProviderModels = DB::table('ai_api_integration_models')
            ->where('enabled', true)->select('model', DB::raw('COUNT(*) as total'))
            ->groupBy('model')->having('total', '=', 1)->pluck('model');
        DB::table('ai_api_integration_models')->whereIn('model', $singleProviderModels)
            ->update(['is_default' => false, 'updated_at' => now()]);
    }

    public function down(): void {}
};
