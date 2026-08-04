<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('copywriting_document_materials', function (Blueprint $table) {
            $table->foreignId('copywriting_document_id')->constrained('copywriting_documents')->cascadeOnDelete();
            $table->foreignId('content_material_id')->constrained('content_materials')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->primary(['copywriting_document_id', 'content_material_id'], 'copywriting_material_primary');
            $table->index(['copywriting_document_id', 'position'], 'copywriting_material_position');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('copywriting_document_materials');
    }
};
