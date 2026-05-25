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
        Schema::create('archive_analyzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('archive_id')->comment('归属哪份档案')->constrained('archives', 'id')->cascadeOnDelete()->cascadeOnUpdate();
            $table->mediumText('solutions')->nullable()->comment('AI生成的咨询方案');
            $table->tinyInteger('solutions_status')->default(0)->nullable()->comment('生成状态：-1=失败 0=未生成 1=生成中 2=完成');
            $table->unsignedBigInteger('message_id')->nullable()->comment('当前正在进行的AI对话ID');
            $table->json('message_history')->nullable()->comment('历史AI对话ID');
            $table->unsignedBigInteger('file_audio_id')->nullable()->comment('咨询过程录音文件');
            $table->mediumText('summary')->nullable()->comment('AI对整个咨询过程的总结分析');
            $table->unsignedTinyInteger('summary_status')->nullable()->default(0)->comment('是否已生成总结分析：0=未生成 1=生成中 2=完成');
            $table->unsignedTinyInteger('status')->nullable()->default(0)->comment('咨询状态：0=咨询中 1=咨询完成');
            $table->timestamps();

            $table->index('archive_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('archive_analyzes');
    }
};
