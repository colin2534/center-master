<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('channel_trade_no', 127)->nullable()->after('channel_order_id')->index();
            $table->string('channel_payway', 31)->nullable()->after('channel_trade_no')->index();
            $table->string('channel_payway_name', 63)->nullable()->after('channel_payway');
            $table->string('channel_sub_payway', 31)->nullable()->after('channel_payway_name');
            $table->string('channel_order_status', 63)->nullable()->after('channel_sub_payway')->index();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'channel_trade_no',
                'channel_payway',
                'channel_payway_name',
                'channel_sub_payway',
                'channel_order_status',
            ]);
        });
    }
};
