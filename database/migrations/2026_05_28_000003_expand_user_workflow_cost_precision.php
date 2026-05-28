<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_workflows', function (Blueprint $table) {
            $table->decimal('fixed_fee_amount', 12, 4)->default(0)->change();
            $table->decimal('cost', 12, 4)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('user_workflows', function (Blueprint $table) {
            $table->integer('fixed_fee_amount')->default(0)->change();
            $table->integer('cost')->default(0)->change();
        });
    }
};
