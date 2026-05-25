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
        Schema::create('order_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->comment('订单 ID');
            $table->string('type', 31)->comment('交易类型');
            $table->json('data')->comment('交易数据');
            $table->decimal('price', 10, 2)->comment('交易金额');
            $table->timestamp('transaction_at')->comment('交易时间');
            $table->timestamps();

            $table->index('order_id');
            $table->index('type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_transactions');
    }
};
