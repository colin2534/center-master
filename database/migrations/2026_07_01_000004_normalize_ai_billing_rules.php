<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ai_gateway_model_policies')) {
            return;
        }

        DB::table('ai_gateway_model_policies')
            ->where('type', 'image')
            ->update([
                'image_price' => 0.30,
                'request_price' => 0,
                'billing_multiplier' => 1,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (!Schema::hasTable('ai_gateway_model_policies')) {
            return;
        }

        DB::table('ai_gateway_model_policies')
            ->where('type', 'image')
            ->update([
                'image_price' => 0,
                'billing_multiplier' => 2,
                'updated_at' => now(),
            ]);
    }
};
