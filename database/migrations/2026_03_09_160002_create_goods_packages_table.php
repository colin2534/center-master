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
        Schema::create('goods_packages', function (Blueprint $table) {
            $table->id();
            $table->string('title', 127)->comment('商品包标题');
            $table->string('detail', 511)->nullable()->comment('商品包详细介绍');
            $table->json('goods')->comment('包含的商品列表，格式：[{goods_id: 1, num: 1}, ...]');
            $table->json('group_price')->comment('用户组定价，格式：{0: 100, 1: 60, 2: 50}，0 为默认价');
            $table->boolean('is_enable')->default(false)->nullable()->comment('是否上架');
            $table->string('note', 255)->nullable()->comment('内部备注');
            $table->timestamps();

            $table->index('is_enable');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('goods_packages');
    }
};
