<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_material_folders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('name', 100);
            $table->string('color', 24)->default('slate');
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::table('content_sources', function (Blueprint $table) {
            $table->foreignId('folder_id')->nullable()->after('user_id')->constrained('content_material_folders')->nullOnDelete();
        });

        Schema::table('content_materials', function (Blueprint $table) {
            $table->foreignId('folder_id')->nullable()->after('user_id')->constrained('content_material_folders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('content_materials', fn (Blueprint $table) => $table->dropConstrainedForeignId('folder_id'));
        Schema::table('content_sources', fn (Blueprint $table) => $table->dropConstrainedForeignId('folder_id'));
        Schema::dropIfExists('content_material_folders');
    }
};
