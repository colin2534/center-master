<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('production_voices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('voice_id', 250);
            $table->string('model', 160);
            $table->string('workspace_host');
            $table->string('kind', 20);
            $table->string('preview_path')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('production_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('voice_id')->constrained('production_voices');
            $table->string('kind', 20);
            $table->string('status', 20)->default('queued');
            $table->text('text');
            $table->decimal('rate', 3, 1)->default(1);
            $table->unsignedTinyInteger('volume')->default(50);
            $table->string('instruction', 100)->nullable();
            $table->string('request_key', 80);
            $table->string('audio_path')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'request_key']);
        });
    }
    public function down(): void { Schema::dropIfExists('production_tasks'); Schema::dropIfExists('production_voices'); }
};
