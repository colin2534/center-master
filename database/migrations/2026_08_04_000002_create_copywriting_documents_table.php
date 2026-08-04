<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('copywriting_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->json('knowledge_asset_ids')->nullable();
            $table->string('title', 500);
            $table->longText('content');
            $table->json('source_content_snapshot')->nullable();
            $table->string('platform', 32)->default('unlimited')->index();
            $table->string('category', 80)->nullable()->index();
            $table->unsignedInteger('target_length')->nullable();
            $table->string('generation_mode', 32)->default('manual')->index();
            $table->string('model', 160)->nullable();
            $table->text('generation_instruction')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('copywriting_documents');
    }
};
