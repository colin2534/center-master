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
        Schema::create('order_merchants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 127)->comment('商户名称');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0=禁用，1=启用');

            // 微信支付配置
            $table->string('wx_mchid', 63)->nullable()->comment('微信支付商户号');
            $table->string('wx_appid', 63)->nullable()->comment('微信支付应用 AppID');
            $table->text('wx_api_v3_key')->nullable()->comment('微信支付 API v3 密钥');
            $table->text('wx_cert_serial_no')->nullable()->comment('微信支付证书序列号');
            $table->text('wx_private_cert')->nullable()->comment('微信支付商户私钥证书');
            $table->text('wx_public_key')->nullable()->comment('微信支付公钥');
            $table->unsignedTinyInteger('wx_verify_type')->nullable()->default(0)->comment('微信支付验签方式：0=平台证书，1=微信支付公钥');

            // 支付宝配置
            $table->string('alipay_app_id', 63)->nullable()->comment('支付宝应用 AppID');
            $table->string('alipay_sign_type', 31)->nullable()->default('RSA2')->comment('支付宝签名类型');
            $table->text('alipay_private_key')->nullable()->comment('支付宝应用私钥');
            $table->text('alipay_public_key')->nullable()->comment('支付宝公钥');

            $table->text('note')->nullable()->comment('备注');
            $table->timestamps();

            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_merchants');
    }
};
