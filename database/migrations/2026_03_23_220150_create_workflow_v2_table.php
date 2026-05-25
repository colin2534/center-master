<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{

    public function up(): void
    {
        Schema::create('workflow_v2', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedSmallInteger('type')->comment('工作流类型');
            $table->tinyInteger('status')->default(0)->nullable()->comment('状态，-1:执行失败 0:执行中 1:成功');
            $table->json('input_data')->nullable()->comment('输入参数');
            $table->json('output_data')->nullable()->comment('输出结果');
            $table->string('execute_id', 63);
            $table->timestamps();
            $table->index('type', 'execute_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_v2');
    }
};
