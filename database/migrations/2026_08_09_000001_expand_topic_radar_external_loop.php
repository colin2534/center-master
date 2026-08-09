<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topic_radar_discoveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('topic_radar_rule_id')->nullable()->constrained('topic_radar_rules')->nullOnDelete();
            $table->foreignId('content_material_id')->nullable()->constrained('content_materials')->nullOnDelete();
            $table->string('source_platform', 32)->index();
            $table->string('source_type', 32)->index();
            $table->string('external_id', 191)->nullable();
            $table->string('identity_hash', 64)->unique();
            $table->string('content_type', 32)->nullable()->index();
            $table->string('title', 500)->nullable();
            $table->text('summary')->nullable();
            $table->longText('content')->nullable();
            $table->string('source_url', 1000)->nullable();
            $table->string('author_name', 160)->nullable();
            $table->string('author_external_id', 191)->nullable();
            $table->json('metrics')->nullable();
            $table->json('raw_snapshot')->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('first_seen_at')->index();
            $table->timestamp('last_seen_at')->index();
            $table->timestamps();

            $table->unique(['user_id', 'source_platform', 'external_id'], 'topic_radar_discovery_external_unique');
        });

        Schema::create('topic_radar_topics', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('topic_radar_rule_id')->nullable()->constrained('topic_radar_rules')->nullOnDelete();
            $table->string('canonical_key', 96)->nullable()->index();
            $table->string('title', 500);
            $table->text('summary')->nullable();
            $table->json('audience')->nullable();
            $table->json('pain_points')->nullable();
            $table->json('keywords')->nullable();
            $table->json('scores')->nullable();
            $table->decimal('total_score', 6, 2)->default(0)->index();
            $table->unsignedInteger('discovery_count')->default(0);
            $table->unsignedInteger('evidence_count')->default(0);
            $table->unsignedInteger('source_count')->default(0);
            $table->string('status', 32)->default('pending')->index();
            $table->timestamp('first_seen_at')->index();
            $table->timestamp('last_seen_at')->index();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'topic_radar_rule_id', 'status'], 'topic_radar_topic_rule_status_index');
        });

        Schema::create('topic_radar_discovery_topic', function (Blueprint $table) {
            $table->foreignId('topic_radar_topic_id')->constrained('topic_radar_topics')->cascadeOnDelete();
            $table->foreignId('topic_radar_discovery_id')->constrained('topic_radar_discoveries')->cascadeOnDelete();
            $table->decimal('relevance_score', 6, 2)->default(0);
            $table->string('evidence_role', 32)->default('supporting');
            $table->timestamps();

            $table->primary(['topic_radar_topic_id', 'topic_radar_discovery_id'], 'topic_radar_discovery_topic_primary');
            $table->index(['topic_radar_discovery_id', 'evidence_role'], 'topic_radar_discovery_topic_evidence_index');
        });

        Schema::create('topic_radar_keywords', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('topic_radar_rule_id')->nullable()->constrained('topic_radar_rules')->nullOnDelete();
            $table->string('keyword', 160);
            $table->string('source', 32)->default('manual')->index();
            $table->json('source_metadata')->nullable();
            $table->string('status', 32)->default('active')->index();
            $table->decimal('weight', 8, 2)->default(1);
            $table->unsignedInteger('hit_count')->default(0);
            $table->timestamp('first_hit_at')->nullable();
            $table->timestamp('last_hit_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'topic_radar_rule_id', 'keyword'], 'topic_radar_keyword_unique');
        });

        Schema::create('topic_radar_run_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_radar_run_id')->constrained('topic_radar_runs')->cascadeOnDelete();
            $table->string('step_key', 64);
            $table->string('status', 32)->default('pending')->index();
            $table->unsignedInteger('input_count')->default(0);
            $table->unsignedInteger('output_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->decimal('cost', 14, 6)->default(0);
            $table->text('error_message')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['topic_radar_run_id', 'step_key'], 'topic_radar_run_step_unique');
        });

        $this->migrateLegacyCandidates();
    }

    public function down(): void
    {
        Schema::dropIfExists('topic_radar_run_steps');
        Schema::dropIfExists('topic_radar_keywords');
        Schema::dropIfExists('topic_radar_discovery_topic');
        Schema::dropIfExists('topic_radar_topics');
        Schema::dropIfExists('topic_radar_discoveries');
    }

    private function migrateLegacyCandidates(): void
    {
        $maxCandidateId = DB::table('topic_radar_candidates')->max('id');

        if ($maxCandidateId === null) {
            return;
        }

        DB::table('topic_radar_candidates')
            ->where('id', '<=', $maxCandidateId)
            ->chunkById(1000, function ($candidates): void {
                foreach ($candidates as $candidate) {
                    $now = now();
                    $firstSeenAt = $candidate->first_seen_at ?? $candidate->created_at ?? $now;
                    $lastSeenAt = $candidate->last_seen_at ?? $candidate->updated_at ?? $firstSeenAt;
                    $sourcePlatform = $candidate->source_platform ?: 'legacy';
                    $sourceType = $candidate->source_type ?: 'legacy_candidate';
                    $identityHash = hash('sha256', 'legacy:candidate:'.$candidate->id);

                    $topicId = DB::table('topic_radar_topics')->insertGetId([
                        'user_id' => $candidate->user_id,
                        'topic_radar_rule_id' => $candidate->topic_radar_rule_id,
                        'canonical_key' => 'legacy-candidate:'.$candidate->id,
                        'title' => $candidate->title,
                        'summary' => $candidate->summary,
                        'keywords' => json_encode([], JSON_UNESCAPED_UNICODE),
                        'scores' => $candidate->scores,
                        'total_score' => $candidate->total_score,
                        'discovery_count' => 1,
                        'evidence_count' => 1,
                        'source_count' => 1,
                        'status' => $candidate->status ?: 'pending',
                        'first_seen_at' => $firstSeenAt,
                        'last_seen_at' => $lastSeenAt,
                        'reviewed_at' => $candidate->reviewed_at,
                        'created_at' => $candidate->created_at ?? $now,
                        'updated_at' => $candidate->updated_at ?? $now,
                    ]);

                    $discoveryId = DB::table('topic_radar_discoveries')->insertGetId([
                        'user_id' => $candidate->user_id,
                        'topic_radar_rule_id' => $candidate->topic_radar_rule_id,
                        'content_material_id' => $candidate->content_material_id,
                        'source_platform' => $sourcePlatform,
                        'source_type' => $sourceType,
                        'external_id' => 'legacy-candidate:'.$candidate->id,
                        'identity_hash' => $identityHash,
                        'title' => $candidate->title,
                        'summary' => $candidate->summary,
                        'source_url' => $candidate->source_url,
                        'author_name' => $candidate->author_name,
                        'raw_snapshot' => $candidate->evidence,
                        'status' => $candidate->status ?: 'pending',
                        'first_seen_at' => $firstSeenAt,
                        'last_seen_at' => $lastSeenAt,
                        'created_at' => $candidate->created_at ?? $now,
                        'updated_at' => $candidate->updated_at ?? $now,
                    ]);

                    DB::table('topic_radar_discovery_topic')->insert([
                        'topic_radar_topic_id' => $topicId,
                        'topic_radar_discovery_id' => $discoveryId,
                        'relevance_score' => $candidate->total_score,
                        'evidence_role' => 'legacy_candidate',
                        'created_at' => $candidate->created_at ?? $now,
                        'updated_at' => $candidate->updated_at ?? $now,
                    ]);
                }
            });
    }
};
