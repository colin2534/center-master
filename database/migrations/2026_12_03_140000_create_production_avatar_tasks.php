<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('production_avatar_tasks', function (Blueprint $table) {
            $table->id(); $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('voice_id')->constrained('production_voices');
            $table->string('request_key', 80); $table->string('status', 24)->default('queued');
            $table->text('text'); $table->decimal('rate', 3, 1)->default(1); $table->unsignedTinyInteger('volume')->default(50);
            $table->string('instruction', 100)->nullable(); $table->string('ratio', 12);
            $table->string('image_path'); $table->string('audio_path')->nullable(); $table->string('video_path')->nullable();
            $table->string('external_task_id')->nullable(); $table->unsignedInteger('polls')->default(0); $table->text('error')->nullable();
            $table->timestamps(); $table->unique(['user_id', 'request_key']);
        });
    }
    public function down(): void { Schema::dropIfExists('production_avatar_tasks'); }
};
