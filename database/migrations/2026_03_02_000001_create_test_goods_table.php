<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_goods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 127)->comment('测评产品名称');
            $table->json('goods_option')->nullable()->comment('测评系统产品参数设置，数据格式：
{
  // 以版本号为key
  "v2025xxxx": {
    "test": number, // 测评系统的产品编号
    "report": number, // 测评产品下的报告产品编号
    "name": string
  }
}');
            $table->string('goods_enable', 63)->nullable()->comment('启用的测评产品版本');
            $table->integer('file_caver')->default(0)->nullable()->comment('测评封面图片');
            $table->string('note', 511)->nullable()->comment('内部备注');
            $table->json('info_limit')->nullable()->comment('受测者资料限制设定');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_goods');
    }
};
