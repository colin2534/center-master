<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_personal_infos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('type', 50)->comment('信息类型(如:全景信息/核心母题)');
            $table->string('title', 255)->comment('信息标题');
            $table->text('content')->nullable()->comment('信息内容');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_personal_infos');
    }
};
