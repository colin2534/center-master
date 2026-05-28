<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_api_keys', function (Blueprint $table) {
            if (! Schema::hasColumn('platform_api_keys', 'is_default')) {
                $table->boolean('is_default')->default(false)->index();
            }

            if (! Schema::hasColumn('platform_api_keys', 'plain_key_encrypted')) {
                $table->text('plain_key_encrypted')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('platform_api_keys', function (Blueprint $table) {
            if (Schema::hasColumn('platform_api_keys', 'plain_key_encrypted')) {
                $table->dropColumn('plain_key_encrypted');
            }

            if (Schema::hasColumn('platform_api_keys', 'is_default')) {
                $table->dropColumn('is_default');
            }
        });
    }
};
