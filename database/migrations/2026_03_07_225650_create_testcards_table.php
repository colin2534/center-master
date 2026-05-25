<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_cards', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index()->comment('所属用户');
            $table->foreignId('group_id')->nullable()->constrained('test_card_groups', 'id')->nullOnDelete();
            $table->string('password', 6)->comment('测评卡登录密码');
            $table->boolean('view_report')->default(false)->nullable()->comment('受测者是否可看测评报告');
            $table->foreignId('goods_id')->nullable()->constrained('test_goods', 'id')->nullOnDelete();
            $table->string('goods_version')->nullable()->comment('测评系统的产品版本');
            $table->unsignedBigInteger('api_test_id')->nullable()->comment('测评系统的测评记录编号');
            $table->unsignedBigInteger('api_report_id')->nullable()->comment('测评系统的测评记录生成的报告的编号');
            $table->boolean('test_finish')->default(false)->nullable()->comment('是否完成测评');
            $table->boolean('report_finish')->default(false)->nullable()->comment('是否已生成报告');
            $table->json('user_info')->nullable()->comment('受测者资料');
            $table->json('exchange_log')->nullable()->comment('测评卡附带的课程、陪跑课等兑换记录');
            $table->string('note', 522)->nullable()->comment('备注信息');
            $table->timestamp('expired_at')->nullable()->comment('测评卡过期时间');
            $table->rememberToken();
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('test_cards');
    }
};
