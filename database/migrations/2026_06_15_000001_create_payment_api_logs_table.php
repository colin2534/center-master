<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_api_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 31)->index();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('out_trade_no', 127)->nullable()->index();
            $table->string('endpoint', 127);
            $table->string('method', 12)->default('POST');
            $table->longText('request_payload')->nullable();
            $table->longText('response_payload')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('result_code', 64)->nullable()->index();
            $table->string('biz_result_code', 64)->nullable()->index();
            $table->boolean('success')->default(false)->index();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_api_logs');
    }
};
