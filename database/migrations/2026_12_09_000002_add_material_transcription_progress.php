<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { Schema::table('content_materials', fn (Blueprint $table) => $table->string('transcription_progress')->nullable()); }
    public function down(): void { Schema::table('content_materials', fn (Blueprint $table) => $table->dropColumn('transcription_progress')); }
};
