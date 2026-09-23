<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('platform', 32)->index();
            $table->string('account_name', 80);
            $table->string('display_name', 120);
            $table->string('phone_alias', 40)->nullable();
            $table->string('homepage_url', 1000)->nullable();
            $table->string('positioning', 500)->nullable();
            $table->string('login_status', 24)->default('unchecked')->index();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_published_at')->nullable()->index();
            $table->text('notes')->nullable();
            $table->boolean('enabled')->default(true)->index();
            $table->timestamps();
            $table->unique(['user_id', 'platform', 'account_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
