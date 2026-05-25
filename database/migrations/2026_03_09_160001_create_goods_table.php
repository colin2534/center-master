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
        Schema::create('goods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 127)->comment('商品名称');
            $table->string('goods_type', 63)->comment('商品类型');
            $table->json('goods_data')->nullable()->comment('商品类型扩展数据，JSON 格式');
            $table->string('note', 255)->nullable()->comment('内部备注');
            $table->timestamps();

            $table->index('goods_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('goods');
    }
};
