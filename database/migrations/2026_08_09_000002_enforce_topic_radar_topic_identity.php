<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topic_radar_topics', function (Blueprint $table) {
            $table->unsignedBigInteger('canonical_rule_scope')->default(0);
        });

        DB::table('topic_radar_topics')->whereNotNull('topic_radar_rule_id')->update([
            'canonical_rule_scope' => DB::raw('topic_radar_rule_id'),
        ]);

        Schema::table('topic_radar_topics', function (Blueprint $table) {
            $table->unique(
                ['user_id', 'canonical_rule_scope', 'canonical_key'],
                'topic_radar_topic_canonical_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('topic_radar_topics', function (Blueprint $table) {
            $table->dropUnique('topic_radar_topic_canonical_unique');
            $table->dropColumn('canonical_rule_scope');
        });
    }
};
