<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'referrer_user_id')) {
                $table->unsignedBigInteger('referrer_user_id')->nullable()->after('top_agent_id')->comment('推荐人用户ID');
                $table->index('referrer_user_id');
            }

            if (! Schema::hasColumn('users', 'referral_reward_total')) {
                $table->decimal('referral_reward_total', 10, 2)->default(0)->after('referrer_user_id')->comment('累计推荐奖励');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'referrer_user_id')) {
                $table->dropIndex(['referrer_user_id']);
                $table->dropColumn('referrer_user_id');
            }

            if (Schema::hasColumn('users', 'referral_reward_total')) {
                $table->dropColumn('referral_reward_total');
            }
        });
    }
};
