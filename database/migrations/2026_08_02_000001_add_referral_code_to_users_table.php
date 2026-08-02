<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_code', 8)->nullable()->after('referral_reward_total');
        });

        $used = [];
        DB::table('users')->select('id')->orderBy('id')->each(function ($user) use (&$used) {
            do {
                $code = $this->randomCode();
            } while (isset($used[$code]));

            $used[$code] = true;
            DB::table('users')->where('id', $user->id)->update(['referral_code' => $code]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('referral_code');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['referral_code']);
            $table->dropColumn('referral_code');
        });
    }

    private function randomCode(): string
    {
        $code = '';
        $lastIndex = strlen(self::ALPHABET) - 1;

        for ($index = 0; $index < 8; $index++) {
            $code .= self::ALPHABET[random_int(0, $lastIndex)];
        }

        return $code;
    }
};
