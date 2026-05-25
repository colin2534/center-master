<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ChangeTypeColumnToStringInUserWorkflowsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 🚨 注意：如果使用较老版本的 Laravel，修改字段需要先安装 doctrine/dbal
        // 请运行: composer require doctrine/dbal
        // 否则 Schema::table() 中的 change() 方法将不可用

        Schema::table('user_workflows', function (Blueprint $table) {
            // 将 type 字段从整型修改为字符串类型
            $table->string('type', 255)->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('user_workflows', function (Blueprint $table) {
            // 回滚：将 type 字段从字符串改回整型
            // 注意：这里使用 tinyInteger，因为通常类型字段的值范围较小
            $table->tinyInteger('type')->change();
        });
    }
}
