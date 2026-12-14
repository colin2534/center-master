<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('production_avatar_tasks', function (Blueprint $table) { $table->string('engine', 24)->default('infinitetalk'); }); }
    public function down(): void { Schema::table('production_avatar_tasks', function (Blueprint $table) { $table->dropColumn('engine'); }); }
};
