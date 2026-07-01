<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recharge_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('sort_order')->unique();
            $table->decimal('recharge_amount', 10, 2);
            $table->decimal('credit_amount', 10, 2);
            $table->timestamps();
        });

        DB::table('recharge_plans')->insert([
            ['sort_order' => 1, 'recharge_amount' => 10, 'credit_amount' => 10, 'created_at' => now(), 'updated_at' => now()],
            ['sort_order' => 2, 'recharge_amount' => 20, 'credit_amount' => 20, 'created_at' => now(), 'updated_at' => now()],
            ['sort_order' => 3, 'recharge_amount' => 50, 'credit_amount' => 50, 'created_at' => now(), 'updated_at' => now()],
            ['sort_order' => 4, 'recharge_amount' => 100, 'credit_amount' => 100, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('recharge_plans');
    }
};
