<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_materials', function (Blueprint $table) {
            $table->string('transcription_task_id', 191)->nullable()->index()->after('transcript');
            $table->string('transcription_status', 32)->nullable()->index()->after('transcription_task_id');
            $table->text('transcription_error')->nullable()->after('transcription_status');
            $table->json('transcript_segments')->nullable()->after('cleaned_text');
            $table->timestamp('transcribed_at')->nullable()->after('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('content_materials', function (Blueprint $table) {
            $table->dropColumn(['transcription_task_id', 'transcription_status', 'transcription_error', 'transcript_segments', 'transcribed_at']);
        });
    }
};
