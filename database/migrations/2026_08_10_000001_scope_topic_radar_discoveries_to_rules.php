<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topic_radar_discoveries', function (Blueprint $table): void {
            $table->dropUnique('topic_radar_discoveries_identity_hash_unique');
            $table->dropUnique('topic_radar_discovery_external_unique');
            $table->unique(
                ['user_id', 'topic_radar_rule_id', 'identity_hash'],
                'topic_radar_discovery_rule_identity_unique'
            );
            $table->unique(
                ['user_id', 'topic_radar_rule_id', 'source_platform', 'external_id'],
                'topic_radar_discovery_rule_external_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('topic_radar_discoveries', function (Blueprint $table): void {
            $table->dropUnique('topic_radar_discovery_rule_identity_unique');
            $table->dropUnique('topic_radar_discovery_rule_external_unique');
            $table->unique('identity_hash');
            $table->unique(
                ['user_id', 'source_platform', 'external_id'],
                'topic_radar_discovery_external_unique'
            );
        });
    }
};
