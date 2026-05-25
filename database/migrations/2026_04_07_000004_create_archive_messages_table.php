<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('archive_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('archive_id')->comment('归属哪份档案')->constrained('archives', 'id')->cascadeOnDelete()->cascadeOnUpdate();
            $table->json('message')->comment('对话记录内容，json格式');
            $table->tinyInteger('status')->nullable()->default(0)->comment('状态：0=等待AI回复；1=等待用户发送消息');
            $table->string('role', 63)->default('default')->nullable()->comment('AI角色标识');
            $table->string('title')->nullable()->comment('对话标题，取自用户第一条消息前20字');
            $table->timestamps();

            $table->index('archive_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('archive_messages');
    }
};
