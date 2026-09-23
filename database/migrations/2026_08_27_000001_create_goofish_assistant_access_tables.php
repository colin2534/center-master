<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ai_gateway_user_limits', function (Blueprint $table) {
            $table->timestamp('goofish_assistant_expires_at')->nullable()->after('xhs_assistant_expires_at');
        });

        Schema::create('goofish_assistant_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_identifier_hash', 64);
            $table->string('name', 100);
            $table->string('token_prefix', 24)->index();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'device_identifier_hash']);
        });

        Schema::create('goofish_assistant_authorization_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('user_code', 8)->unique();
            $table->string('device_identifier_hash', 64);
            $table->string('device_name', 100);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->text('device_token_encrypted')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goofish_assistant_authorization_sessions');
        Schema::dropIfExists('goofish_assistant_devices');
        Schema::table('ai_gateway_user_limits', fn (Blueprint $table) => $table->dropColumn('goofish_assistant_expires_at'));
    }
};
