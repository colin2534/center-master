<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_materials', function (Blueprint $table) {
            $table->timestamp('link_extracted_at')->nullable()->index()->after('last_synced_at');
        });

        DB::table('content_materials')
            ->where('source_method', 'link')
            ->update(['link_extracted_at' => DB::raw('COALESCE(first_collected_at, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('content_materials', function (Blueprint $table) {
            $table->dropColumn('link_extracted_at');
        });
    }
};
