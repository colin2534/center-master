<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topic_radar_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('name', 160);
            $table->json('keywords');
            $table->json('excluded_keywords')->nullable();
            $table->json('platforms')->nullable();
            $table->json('recommended_formats')->nullable();
            $table->unsignedInteger('minimum_interactions')->default(0);
            $table->unsignedTinyInteger('lookback_days')->default(30);
            $table->boolean('enabled')->default(true)->index();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create('topic_radar_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('topic_radar_rule_id')->nullable()->constrained('topic_radar_rules')->nullOnDelete();
            $table->string('trigger', 24)->default('manual');
            $table->string('status', 24)->default('running')->index();
            $table->string('scoring_version', 24)->default('v1');
            $table->json('config_snapshot')->nullable();
            $table->unsignedInteger('scanned_count')->default(0);
            $table->unsignedInteger('selected_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('topic_radar_candidates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('topic_radar_rule_id')->nullable()->constrained('topic_radar_rules')->nullOnDelete();
            $table->foreignId('content_material_id')->nullable()->constrained('content_materials')->nullOnDelete();
            $table->foreignId('content_trend_topic_id')->nullable()->constrained('content_trend_topics')->nullOnDelete();
            $table->string('candidate_key', 96);
            $table->string('source_type', 24)->index();
            $table->string('source_platform', 32)->nullable()->index();
            $table->string('title', 500);
            $table->text('summary')->nullable();
            $table->string('source_url', 1000)->nullable();
            $table->string('author_name', 160)->nullable();
            $table->decimal('total_score', 6, 2)->default(0)->index();
            $table->decimal('relative_ratio', 10, 2)->nullable();
            $table->decimal('growth_rate', 14, 2)->nullable();
            $table->string('tier', 8)->default('T0')->index();
            $table->string('scoring_version', 24)->default('v1');
            $table->json('scores')->nullable();
            $table->json('evidence')->nullable();
            $table->text('recommendation_reason')->nullable();
            $table->string('adaptation_direction', 500)->nullable();
            $table->json('recommended_formats')->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->text('feedback_note')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'topic_radar_rule_id', 'candidate_key'], 'topic_radar_candidate_unique');
        });

        Schema::create('topic_radar_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_radar_candidate_id')->constrained('topic_radar_candidates')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('from_status', 32);
            $table->string('to_status', 32);
            $table->text('note')->nullable();
            $table->json('candidate_snapshot')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topic_radar_feedback');
        Schema::dropIfExists('topic_radar_candidates');
        Schema::dropIfExists('topic_radar_runs');
        Schema::dropIfExists('topic_radar_rules');
    }
};
