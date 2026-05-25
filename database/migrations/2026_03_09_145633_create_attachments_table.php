<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index()->comment('哪个用户上传的附件');
            $table->string('disk', 31)->comment('文件系统配置的disks');
            $table->string('disk_path', 127)->comment('在disk下的存储路径，例如：2023/12/17');
            $table->string('file_class', 31)->comment('文件分类，可判断此参数对某些文件个性化处理');
            $table->string('file_mime', 127)->nullable();
            $table->string('file_extension', 31)->nullable()->comment('文件后缀名');
            $table->unsignedBigInteger('file_size')->nullable()->comment('文件大小，单位：字节');
            $table->string('file_save_name', 127)->comment('文件保存在disk时，随机生成的文件名');
            $table->string('file_source_name', 255)->nullable()->comment('文件原始名');
            $table->tinyInteger('ext_video_transcode')->default(0)->nullable()->comment('视频文件转码状态：-2:转码异常 -1:不转码 0:待转码 1:转码中 2:完成');
            $table->json('ext_video_info')->nullable()->comment('视频文件转码信息：格式：{
  "1080p": "1080p_145825444.mp4" // 分辨率名称为key，值为转码后的视频文件名
}');
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
