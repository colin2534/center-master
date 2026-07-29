<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_trend_topics', function (Blueprint $table) {
            $table->id();
            $table->string('canonical_key', 64)->unique();
            $table->string('title', 500);
            $table->timestamp('first_seen_at')->index();
            $table->timestamp('last_seen_at')->index();
            $table->unsignedInteger('appearance_count')->default(0);
            $table->unsignedInteger('platform_count')->default(1);
            $table->unsignedInteger('best_rank')->nullable();
            $table->decimal('cross_platform_score', 8, 2)->default(0);
            $table->json('keyword_groups')->nullable();
            $table->json('keywords')->nullable();
            $table->timestamps();
        });

        Schema::create('content_trend_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->index();
            $table->string('source_key', 64)->index();
            $table->string('platform', 32)->index();
            $table->string('list_type', 64)->default('hot');
            $table->string('source_title', 100);
            $table->string('group_key', 32)->default('general')->index();
            $table->string('status', 24)->default('completed')->index();
            $table->unsignedInteger('item_count')->default(0);
            $table->timestamp('upstream_updated_at')->nullable();
            $table->timestamp('captured_at')->index();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });

        Schema::create('content_trend_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_trend_snapshot_id')->constrained('content_trend_snapshots')->cascadeOnDelete();
            $table->foreignId('content_trend_topic_id')->constrained('content_trend_topics')->cascadeOnDelete();
            $table->string('platform', 32)->index();
            $table->string('list_type', 64)->default('hot');
            $table->string('external_id', 191)->nullable();
            $table->string('title', 500);
            $table->text('summary')->nullable();
            $table->string('url', 1000)->nullable();
            $table->unsignedInteger('rank');
            $table->unsignedInteger('previous_rank')->nullable();
            $table->integer('rank_delta')->nullable();
            $table->decimal('heat_value', 20, 2)->nullable();
            $table->string('heat_label', 80)->nullable();
            $table->json('keyword_groups')->nullable();
            $table->json('keywords')->nullable();
            $table->timestamp('captured_at')->index();
            $table->timestamps();

            $table->unique(
                ['content_trend_snapshot_id', 'rank'],
                'content_trend_snapshot_rank_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_trend_entries');
        Schema::dropIfExists('content_trend_snapshots');
        Schema::dropIfExists('content_trend_topics');
    }
};
