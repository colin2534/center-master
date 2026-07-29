<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_gateway_user_limits', function (Blueprint $table) {
            $table->timestamp('xhs_assistant_expires_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('ai_gateway_user_limits', function (Blueprint $table) {
            $table->dropColumn('xhs_assistant_expires_at');
        });
    }
};
