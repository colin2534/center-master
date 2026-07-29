<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_generation_tasks', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('status', 24)->default('processing')->index();
            $table->string('model', 80);
            $table->string('prompt_hash', 64);
            $table->json('images')->nullable();
            $table->string('gateway_request_id')->nullable()->index();
            $table->decimal('billed_amount', 10, 4)->default(0);
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_generation_tasks');
    }
};
