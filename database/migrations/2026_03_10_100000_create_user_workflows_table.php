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
        Schema::create('user_workflows', function (Blueprint $table) {
            $table->id(); // 主键ID
            $table->foreignId('user_id')->constrained('users', 'id')->onDelete('cascade')->comment('用户ID，关联users表');
            $table->integer('type')->comment('工作流类型标识（Integer）');
            $table->json('input_data')->nullable()->comment('工作流输入数据，JSON格式');
            $table->string('execute_id')->nullable()->comment('Coze平台执行编号，异步轮询凭证');
            $table->tinyInteger('status')->default(0)->comment('状态：-1=失败, 0=默认, 1=执行中, 2=成功');
            $table->boolean('is_fixed_fee')->default(false)->comment('是否为固定扣费');
            $table->integer('fixed_fee_amount')->default(0)->comment('固定扣费的积分数额');
            $table->json('output_data')->nullable()->comment('工作流输出数据，JSON格式');
            $table->integer('cost')->default(0)->comment('最终扣除的算力');
            $table->integer('token_usage')->default(0)->comment('真实消耗的Token');
            $table->timestamps(); // created_at, updated_at
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_workflows');
    }
};
