<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_api_integrations', function (Blueprint $table) {
            $table->id();
            $table->string('category', 24)->index();
            $table->string('name', 80);
            $table->string('provider', 60)->index();
            $table->string('base_url', 500);
            $table->text('api_key')->nullable();
            $table->string('model', 160);
            $table->string('endpoint_path', 240)->nullable();
            $table->boolean('enabled')->default(true)->index();
            $table->boolean('is_default')->default(false)->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['category', 'is_default'], 'ai_api_integrations_category_default');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_api_integrations');
    }
};
