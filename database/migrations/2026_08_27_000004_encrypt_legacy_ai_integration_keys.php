<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('ai_api_integrations')) return;
        DB::table('ai_api_integrations')->select('id', 'api_key')->whereNotNull('api_key')
            ->orderBy('id')->each(function ($row) {
                if (trim((string) $row->api_key) === '') return;
                try {
                    Crypt::decryptString((string) $row->api_key);
                } catch (\Throwable) {
                    DB::table('ai_api_integrations')->where('id', $row->id)
                        ->update(['api_key' => Crypt::encryptString((string) $row->api_key), 'updated_at' => now()]);
                }
            });
        DB::table('ai_api_integrations')->where('provider', 'openlux')
            ->where('name', 'like', 'Yunwu%')
            ->update(['name' => DB::raw("REPLACE(name, 'Yunwu', 'OpenLux')"), 'updated_at' => now()]);
    }

    public function down(): void {}
};
