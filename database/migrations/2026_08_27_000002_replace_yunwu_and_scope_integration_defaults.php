<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('ai_api_integrations')) return;

        DB::table('ai_api_integrations')
            ->where(function ($query) {
                $query->where('provider', 'yunwu')
                    ->orWhere('base_url', 'like', '%yunwu.ai%');
            })
            ->update([
                'provider' => 'openlux',
                'base_url' => rtrim((string) config('ai_gateway.openlux_image_base_url', 'https://api.openlux.ai/v1'), '/'),
                'updated_at' => now(),
            ]);

        if (Schema::hasTable('ai_gateway_model_policies')) {
            DB::table('ai_gateway_model_policies')->where('provider', 'yunwu')
                ->update(['provider' => 'openlux', 'updated_at' => now()]);
        }

        $duplicates = DB::table('ai_api_integrations')->where('is_default', true)
            ->select('category', 'model', DB::raw('COUNT(*) as total'))
            ->groupBy('category', 'model')->having('total', '>', 1)->get();
        foreach ($duplicates as $duplicate) {
            $keep = DB::table('ai_api_integrations')->where('category', $duplicate->category)
                ->where('model', $duplicate->model)->where('is_default', true)->min('id');
            DB::table('ai_api_integrations')->where('category', $duplicate->category)
                ->where('model', $duplicate->model)->where('id', '!=', $keep)->update(['is_default' => false]);
        }
    }

    public function down(): void {}
};
