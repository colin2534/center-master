<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('archive_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('archive_id')->comment('归属哪份档案')->constrained('archives', 'id')->cascadeOnDelete()->cascadeOnUpdate();
            $table->unsignedTinyInteger('type')->comment('资料类型：1=自定义资料,2=青少年学习能力测评数据,3=儿童学习能力测评数据,4=父母效能测评数据');
            $table->string('name')->comment('资料名称');
            $table->mediumText('text')->nullable()->comment('资料内容，纯文本');
            $table->text('custom_prompt')->nullable()->comment('自定义资料的提示词');
            $table->boolean('expired')->default(false)->nullable()->comment('该资料是否已过期，过期资料在AI分析时，需要忽略');
            $table->tinyInteger('ext_status')->default(0)->nullable()->comment('额外数据-状态');
            $table->json('ext_data')->nullable()->comment('额外数据');
            $table->timestamps();

            $table->index('archive_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('archive_data');
    }
};
