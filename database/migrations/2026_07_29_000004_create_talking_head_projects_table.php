<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talking_head_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index();
            $table->string('title')->default('未命名口播项目');
            $table->string('status', 32)->default('draft')->index();
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->json('payload')->nullable();
            $table->timestamp('script_confirmed_at')->nullable();
            $table->timestamp('audio_confirmed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talking_head_projects');
    }
};
