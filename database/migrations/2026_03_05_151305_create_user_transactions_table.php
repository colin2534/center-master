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
        Schema::create('user_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->comment('用户 ID');
            $table->string('point_type', 31)->comment('积分类型');
            $table->boolean('type')->comment('交易类型：true=收入，false=支出');
            $table->decimal('price', 10, 2)->comment('交易金额');
            $table->unsignedBigInteger('order_id')->nullable()->comment('系统订单号');
            $table->string('detail', 255)->comment('交易描述');
            $table->json('transaction_data')->comment('交易数据');
            $table->unsignedTinyInteger('transaction_type')->comment('交易类型');
            $table->timestamp('transaction_at')->comment('交易日期');
            $table->timestamps();

            $table->index('user_id');
            $table->index('type');
            $table->index('transaction_type');
            $table->index('order_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_transactions');
    }
};
