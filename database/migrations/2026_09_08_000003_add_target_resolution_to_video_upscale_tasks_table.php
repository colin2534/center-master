<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('video_upscale_tasks', function (Blueprint $table) {
            $table->string('target_resolution', 10)->default('1K')->after('source_url');
        });
    }

    public function down(): void
    {
        Schema::table('video_upscale_tasks', function (Blueprint $table) {
            $table->dropColumn('target_resolution');
        });
    }
};
