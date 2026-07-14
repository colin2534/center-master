<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_sources', function (Blueprint $table) {
            $table->string('avatar_url', 1000)->nullable()->after('source_url');
            $table->json('profile_data')->nullable()->after('config');
            $table->string('sync_frequency', 32)->default('manual')->after('enabled');
            $table->string('last_sync_status', 32)->nullable()->after('last_synced_at');
            $table->unsignedInteger('last_sync_count')->default(0)->after('last_sync_status');
            $table->text('last_error')->nullable()->after('last_sync_count');
        });
    }

    public function down(): void
    {
        Schema::table('content_sources', function (Blueprint $table) {
            $table->dropColumn(['avatar_url', 'profile_data', 'sync_frequency', 'last_sync_status', 'last_sync_count', 'last_error']);
        });
    }
};
