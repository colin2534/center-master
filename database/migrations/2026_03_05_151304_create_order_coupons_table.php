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
        Schema::create('order_coupons', function (Blueprint $table) {
            $table->id();
            $table->char('code', 10)->comment('优惠券验证码');
            $table->unsignedTinyInteger('type')->comment('券类型');
            $table->decimal('voucher_price', 10, 2)->nullable()->comment('抵扣金额');
            $table->decimal('coupon_ratio', 10, 2)->nullable()->comment('折扣比例');
            $table->unsignedMediumInteger('create_at_admin_id')->nullable()->comment('创建管理员 ID');
            $table->unsignedBigInteger('user_id')->nullable()->comment('绑定用户');
            $table->unsignedSmallInteger('goods_type')->nullable()->comment('适用商品类型');
            $table->unsignedInteger('goods_id')->default(0)->comment('适用商品 ID（0 表示对该类型所有商品生效）');
            $table->unsignedTinyInteger('use_type')->comment('使用类型');
            $table->mediumInteger('use_count')->default(0)->comment('可使用次数');
            $table->mediumInteger('used_count')->default(0)->comment('已使用次数');
            $table->tinyInteger('status')->default(1)->comment('状态');
            $table->string('note', 1022)->nullable()->comment('使用说明');
            $table->timestamp('expired_at')->nullable()->comment('过期时间');
            $table->timestamps();

            $table->index('code');
            $table->index('user_id');
            $table->index(['goods_type', 'goods_id']);
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_coupons');
    }
};
