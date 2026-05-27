<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_gateway_model_policies', function (Blueprint $table) {
            $table->decimal('cached_input_token_price', 12, 6)->default(0)->after('output_token_price');
            $table->unsignedInteger('token_price_unit')->default(1000000)->after('cached_input_token_price');
        });

        Schema::table('ai_gateway_request_logs', function (Blueprint $table) {
            $table->unsignedInteger('cached_tokens')->nullable()->after('completion_tokens');
        });

        DB::table('ai_gateway_model_policies')->update([
            'billing_multiplier' => 2,
            'request_price' => 0,
            'image_price' => 0,
            'token_price_unit' => 1000000,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('ai_gateway_request_logs', function (Blueprint $table) {
            $table->dropColumn('cached_tokens');
        });

        Schema::table('ai_gateway_model_policies', function (Blueprint $table) {
            $table->dropColumn(['cached_input_token_price', 'token_price_unit']);
        });
    }
};
