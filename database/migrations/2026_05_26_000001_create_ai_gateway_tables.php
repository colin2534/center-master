<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_api_keys', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('name')->default('Default Key');
            $table->string('key_prefix', 24)->index();
            $table->string('key_hash', 128)->unique();
            $table->string('status', 24)->default('active')->index();
            $table->json('allowed_models')->nullable();
            $table->unsignedInteger('daily_limit')->nullable();
            $table->unsignedInteger('monthly_limit')->nullable();
            $table->unsignedInteger('image_generation_limit')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 64)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ai_gateway_user_limits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('status', 24)->default('active')->index();
            $table->decimal('balance', 12, 4)->default(0);
            $table->decimal('monthly_quota', 12, 4)->nullable();
            $table->unsignedInteger('daily_limit')->nullable();
            $table->unsignedInteger('monthly_limit')->nullable();
            $table->unsignedInteger('daily_image_limit')->nullable();
            $table->unsignedInteger('monthly_image_limit')->nullable();
            $table->json('allowed_models')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_gateway_request_logs', function (Blueprint $table) {
            $table->id();
            $table->string('request_id', 64)->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('api_key_id')->index();
            $table->string('endpoint', 120);
            $table->string('method', 16)->default('POST');
            $table->string('request_type', 40)->index();
            $table->string('model', 120)->nullable()->index();
            $table->string('upstream_model', 120)->nullable();
            $table->string('status', 24)->index();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedSmallInteger('upstream_status')->nullable();
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->unsignedInteger('total_tokens')->nullable();
            $table->decimal('estimated_cost', 12, 4)->default(0);
            $table->decimal('actual_cost', 12, 4)->nullable();
            $table->decimal('billed_amount', 12, 4)->default(0);
            $table->string('error_code', 120)->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->string('ip', 64)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('request_body_hash', 128)->nullable();
            $table->string('response_body_hash', 128)->nullable();
            $table->timestamps();
        });

        Schema::create('ai_gateway_daily_counters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('api_key_id')->nullable()->index();
            $table->date('date')->index();
            $table->unsignedInteger('request_count')->default(0);
            $table->unsignedInteger('chat_request_count')->default(0);
            $table->unsignedInteger('image_request_count')->default(0);
            $table->decimal('estimated_cost', 12, 4)->default(0);
            $table->decimal('actual_cost', 12, 4)->default(0);
            $table->decimal('billed_amount', 12, 4)->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'api_key_id', 'date'], 'ai_gateway_daily_unique');
        });

        Schema::create('ai_gateway_monthly_counters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('api_key_id')->nullable()->index();
            $table->string('month', 7)->index();
            $table->unsignedInteger('request_count')->default(0);
            $table->unsignedInteger('chat_request_count')->default(0);
            $table->unsignedInteger('image_request_count')->default(0);
            $table->decimal('estimated_cost', 12, 4)->default(0);
            $table->decimal('actual_cost', 12, 4)->default(0);
            $table->decimal('billed_amount', 12, 4)->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'api_key_id', 'month'], 'ai_gateway_monthly_unique');
        });

        Schema::create('ai_gateway_model_policies', function (Blueprint $table) {
            $table->id();
            $table->string('model', 120)->unique();
            $table->string('provider', 40)->default('yunwu');
            $table->string('upstream_model', 120);
            $table->string('type', 40)->index();
            $table->boolean('enabled')->default(true)->index();
            $table->decimal('input_token_price', 12, 6)->default(0);
            $table->decimal('output_token_price', 12, 6)->default(0);
            $table->decimal('image_price', 12, 4)->default(0);
            $table->decimal('request_price', 12, 4)->default(0);
            $table->decimal('billing_multiplier', 8, 4)->default(1);
            $table->timestamps();
        });

        DB::table('ai_gateway_model_policies')->insert([
            [
                'model' => env('DEFAULT_CHAT_MODEL', 'gpt-5.5'),
                'provider' => 'yunwu',
                'upstream_model' => env('DEFAULT_CHAT_MODEL', 'gpt-5.5'),
                'type' => 'chat',
                'enabled' => true,
                'image_price' => 0,
                'request_price' => 0,
                'billing_multiplier' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'model' => env('DEFAULT_IMAGE_MODEL', 'gpt-image-2'),
                'provider' => 'yunwu',
                'upstream_model' => env('DEFAULT_IMAGE_MODEL', 'gpt-image-2'),
                'type' => 'image',
                'enabled' => true,
                'image_price' => 0,
                'request_price' => 0,
                'billing_multiplier' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_gateway_model_policies');
        Schema::dropIfExists('ai_gateway_monthly_counters');
        Schema::dropIfExists('ai_gateway_daily_counters');
        Schema::dropIfExists('ai_gateway_request_logs');
        Schema::dropIfExists('ai_gateway_user_limits');
        Schema::dropIfExists('platform_api_keys');
    }
};
