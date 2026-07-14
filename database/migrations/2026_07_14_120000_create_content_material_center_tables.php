<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_sources', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('platform', 32)->index();
            $table->string('source_type', 32)->default('account')->index();
            $table->string('name', 160);
            $table->string('external_id', 160)->nullable();
            $table->string('source_url', 1000)->nullable();
            $table->json('config')->nullable();
            $table->boolean('enabled')->default(true)->index();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'platform', 'source_type', 'external_id'], 'content_source_external_unique');
        });

        Schema::create('content_materials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('content_source_id')->nullable()->constrained('content_sources')->nullOnDelete();
            $table->string('source_platform', 32)->default('manual')->index();
            $table->string('source_method', 32)->default('manual')->index();
            $table->string('external_id', 191)->nullable();
            $table->string('source_url', 1000)->nullable();
            $table->string('content_type', 32)->default('video')->index();
            $table->string('status', 32)->default('inbox')->index();
            $table->string('title', 500)->nullable();
            $table->longText('original_text')->nullable();
            $table->longText('transcript')->nullable();
            $table->longText('cleaned_text')->nullable();
            $table->json('ai_analysis')->nullable();
            $table->string('author_name', 160)->nullable();
            $table->string('author_external_id', 191)->nullable();
            $table->string('author_avatar_url', 1000)->nullable();
            $table->string('author_url', 1000)->nullable();
            $table->string('cover_url', 1000)->nullable();
            $table->string('media_url', 1000)->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->json('hashtags')->nullable();
            $table->json('tags')->nullable();
            $table->json('metrics')->nullable();
            $table->json('source_payload')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('first_collected_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'source_platform', 'external_id'], 'content_material_external_unique');
        });

        Schema::create('content_material_metric_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_material_id')->constrained('content_materials')->cascadeOnDelete();
            $table->json('metrics');
            $table->timestamp('captured_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_material_metric_snapshots');
        Schema::dropIfExists('content_materials');
        Schema::dropIfExists('content_sources');
    }
};
