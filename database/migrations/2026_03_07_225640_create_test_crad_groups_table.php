<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_card_groups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('note')->comment('备注信息');
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('test_card_groups');
    }
};
