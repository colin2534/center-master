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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mch_id')->nullable()->comment('支付商户号');
            $table->string('out_trade_no', 63)->nullable()->comment('订单号');
            $table->unsignedBigInteger('user_id')->nullable()->comment('用户 ID');
            $table->unsignedSmallInteger('goods_type')->comment('商品类型');
            $table->unsignedInteger('goods_id')->nullable()->comment('商品编号');
            $table->json('goods_data')->nullable()->comment('商品购买信息');
            $table->decimal('order_price', 10, 2)->nullable()->comment('订单金额');
            $table->decimal('discount_price', 10, 2)->nullable()->comment('优惠金额');
            $table->json('discount_data')->nullable()->comment('优惠详细');
            $table->decimal('freight_price', 10, 2)->nullable()->comment('运费');
            $table->decimal('buyer_pay_price', 10, 2)->nullable()->comment('买家支付金额');
            $table->decimal('refund_price', 10, 2)->nullable()->comment('退款金额');
            $table->json('refund_data')->nullable()->comment('退款详细');
            $table->string('detail', 127)->nullable()->comment('订单详细');
            $table->tinyInteger('status')->nullable()->default(0)->comment('状态');
            $table->unsignedBigInteger('coupon_id')->nullable()->comment('优惠券 ID');
            $table->unsignedTinyInteger('channel')->nullable()->comment('支付渠道');
            $table->decimal('channel_handling_fee', 10, 2)->nullable()->comment('支付渠道手续费');
            $table->string('channel_order_id', 127)->nullable()->comment('支付渠道订单号');
            $table->json('channel_data')->nullable()->comment('支付渠道数据');
            $table->decimal('channel_payment', 10, 2)->nullable()->comment('支付渠道入账金额');
            $table->unsignedTinyInteger('pay_type')->nullable()->comment('支付方式');
            $table->timestamp('pay_date')->nullable()->comment('付款日期');
            $table->timestamp('posted_date')->nullable()->comment('发货日期');
            $table->timestamp('received_date')->nullable()->comment('收货日期');
            $table->timestamp('payport_gained_date')->nullable()->comment('支付渠道入账日期');
            $table->timestamp('refunded_at')->nullable()->comment('退款日期');
            $table->timestamp('expired_at')->nullable()->comment('订单过期时间');
            $table->timestamps();

            $table->index('out_trade_no');
            $table->index('channel_order_id');
            $table->index(['channel', 'channel_order_id'], 'channel_order');
            $table->index(['user_id', 'goods_type', 'goods_id', 'status'], 'goods_order');
            $table->index('mch_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
