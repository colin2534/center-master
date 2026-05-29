<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $inputPrice = (float) env('AI_GATEWAY_DEFAULT_CHAT_INPUT_TOKEN_PRICE', 5);
        $cachedInputPrice = (float) env('AI_GATEWAY_DEFAULT_CHAT_CACHED_INPUT_TOKEN_PRICE', 0.5);
        $outputPrice = (float) env('AI_GATEWAY_DEFAULT_CHAT_OUTPUT_TOKEN_PRICE', 30);
        $unit = max(1, (int) env('AI_GATEWAY_DEFAULT_CHAT_TOKEN_PRICE_UNIT', 1000000));

        DB::table('ai_gateway_model_policies')
            ->where('type', 'chat')
            ->update([
                'input_token_price' => DB::raw("CASE WHEN input_token_price > 0 THEN input_token_price ELSE {$inputPrice} END"),
                'cached_input_token_price' => DB::raw("CASE WHEN cached_input_token_price > 0 THEN cached_input_token_price ELSE {$cachedInputPrice} END"),
                'output_token_price' => DB::raw("CASE WHEN output_token_price > 0 THEN output_token_price ELSE {$outputPrice} END"),
                'token_price_unit' => $unit,
                'request_price' => 0,
                'billing_multiplier' => 2,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('ai_gateway_model_policies')
            ->where('type', 'chat')
            ->update([
                'input_token_price' => 0,
                'cached_input_token_price' => 0,
                'output_token_price' => 0,
                'request_price' => 1,
                'updated_at' => now(),
            ]);
    }
};
