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
        Schema::create('user_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('receiver'); // 收件人
            $table->string('phone', 20); // 手机号
            $table->string('province_code', 20); // 省份编码
            $table->string('province', 63); // 省份
            $table->string('city_code', 20); // 城市编码
            $table->string('city', 63); // 城市
            $table->string('area_code', 20); // 区县编码
            $table->string('area', 63); // 区县
            $table->string('town_code', 20); // 乡镇/街道编码
            $table->string('town', 63); // 乡镇/街道
            $table->string('detail_address'); // 详细地址
            $table->string('remark')->nullable(); // 收货备注
            $table->boolean('is_default')->default(false); // 是否默认地址
            $table->timestamps();

            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_addresses');
    }
};
