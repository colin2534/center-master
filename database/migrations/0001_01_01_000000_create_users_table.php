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
        Schema::create('users', function (Blueprint $table) {
            $table->id()->comment('用户唯一身份标识');
            $table->char('phone', 11)->unique()->comment('手机号');
            $table->unsignedSmallInteger('group_id')->default(0)->nullable()->comment('所属用户组id');
            $table->string('nick_name')->nullable()->comment('用户昵称');
            $table->string('password');
            $table->unsignedTinyInteger('agent_lvl')->default(0)->nullable()->comment('代理等级 0:普通用户 1:总代 2:子代');
            $table->unsignedBigInteger('top_agent_id')->nullable()->comment('上级代理user_id');
            $table->unsignedBigInteger('testcard_logo_file_id')->nullable()->comment('测评卡顶部显示的 logo 图片文件 ID');
            $table->json('testcard_info_form')->nullable()->comment('测评卡自定义问卷表单配置 JSON');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('user_wallets', function (Blueprint $table) {
            $table->foreignId('id')->primary()->constrained('users', 'id')->cascadeOnDelete();
            $table->double('balance')->default(0)->nullable()->comment('正常余额');
            $table->double('balance_locked')->default(0)->nullable()->comment('锁定金额');
            $table->double('workflow_points')->default(0)->nullable()->comment('工作流可用积分');
            $table->double('total_consumption')->default(0)->nullable()->comment('消费总金额');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('user_wallets');
        Schema::dropIfExists('users');
    }
};
