<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ai_api_integrations', function (Blueprint $table) {
            $table->string('model_label', 160)->nullable();
            $table->string('workspace_id', 160)->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('ai_api_integrations', fn (Blueprint $table) => $table->dropColumn(['model_label', 'workspace_id']));
    }
};
