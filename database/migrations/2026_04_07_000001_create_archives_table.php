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
        Schema::create('archives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->comment('归属用户')->constrained('users', 'id')->cascadeOnDelete();
            $table->string('name')->comment('客户名称');
            $table->unsignedInteger('count')->default(0)->nullable()->comment('咨询次数');
            $table->unsignedInteger('data')->default(0)->nullable()->comment('该档案已录入多少份资料');
            $table->unsignedBigInteger('analyze_id')->nullable()->comment('当前正在进行的咨询，没有值则说明没有进行咨询');
            $table->unsignedBigInteger('message_id')->nullable()->comment('当前正在进行的AI对话ID');
            $table->json('message_history')->nullable()->comment('历史AI对话ID');
            $table->timestamps();

            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('archives');
    }
};
