<?php
namespace App\Services;

use App\Exceptions\RunException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class Attachment
{
    /** @var int 图片最大大小（字节）20MB */
    const MAX_IMAGE_SIZE = 20971520;

    /**
     * 保存用户上传的图片
     * @param UploadedFile $file 上传的图片文件
     * @param string $disk 存储到哪个文件系统 disk
     * @param int|null $max_width 最大宽度，超过则等比例缩小
     * @param int|null $max_height 最大高度，超过则等比例缩小
     * @param int|null $user_id
     * @return \App\Models\Attachment
     * @throws RunException
     */
    public static function saveImage(
        UploadedFile $file,
        ?int $max_width = null,
        ?int $max_height = null,
        ?int $user_id = null,
    ): \App\Models\Attachment {
        // 验证是否为图片
        if (!\App\Models\Attachment::isImage($file)) {
            throw new RunException('只能上传图片文件');
        }

        // 验证文件大小（20MB）
        if ($file->getSize() > self::MAX_IMAGE_SIZE) {
            throw new RunException('图片大小不能超过 20MB');
        }

        // 获取图片信息
        $imageInfo = getimagesize($file->getRealPath());
        if (!$imageInfo) {
            throw new RunException('无法读取图片信息');
        }

        $originalWidth = $imageInfo[0];
        $originalHeight = $imageInfo[1];

        // 判断是否需要缩放
        $needResize = false;
        $targetWidth = $originalWidth;
        $targetHeight = $originalHeight;

        if ($max_width !== null && $originalWidth > $max_width) {
            $needResize = true;
            $targetWidth = $max_width;
            $targetHeight = (int) round($originalHeight * ($max_width / $originalWidth));
        }

        if ($max_height !== null && $targetHeight > $max_height) {
            $needResize = true;
            if ($max_width !== null && $originalWidth > $max_width) {
                // 已经按宽度缩放过，重新计算等比例缩放
                $scale = min($max_width / $originalWidth, $max_height / $originalHeight);
                $targetWidth = (int) round($originalWidth * $scale);
                $targetHeight = (int) round($originalHeight * $scale);
            } else {
                // 只按高度缩放
                $targetHeight = $max_height;
                $targetWidth = (int) round($originalWidth * ($max_height / $originalHeight));
            }
        }

        // 处理文件内容
        $fileContent = file_get_contents($file->getRealPath());

        // 如果需要缩放，使用 GD 库处理
        if ($needResize) {
            $manager = new ImageManager(new Driver());
            $image = $manager->read($file->getRealPath());
            $image->scale($targetWidth, $targetHeight);
            $fileContent = $image->encodeByMediaType(quality: 85)->toString();
        }

        // 构建文件数组，调用原有的 save 方法
        $fileData = [
            'source_name' => $file->getClientOriginalName(),
            'content' => $fileContent,
            'mime' => $file->getClientMimeType(),
        ];

        return self::save('file_content', $fileData, \App\Models\Attachment::DISK_IMAGE, \App\Models\Attachment::CLASS_IMAGE, $user_id);
    }

    /**
     * 将文件保存到附件
     * @param string $file_type 文件类型：file_content, file_path, upload_file
     * @param mixed $file 文件内容，详细见函数内代码注释
     * @param string $disk 存储到哪个文件系统 disk
     * @param string $file_class 文件分类
     * @param int|null $user_id
     * @return \App\Models\Attachment
     * @throws RunException
     */
    public static function save(
        string $file_type,
        mixed  $file,
        string $disk=\App\Models\Attachment::DISK_DEFAULT,
        string $file_class=\App\Models\Attachment::CLASS_DEFAULT,
        ?int   $user_id=null,
    ): \App\Models\Attachment
    {

        if (!in_array($file_class, \App\Models\Attachment::All_FILE_CLASS))
            throw new RunException('文件分类错误');
        if (!in_array($disk, \App\Models\Attachment::ALL_DISK))
            throw new RunException('文件存储位置未配置');

        if (empty($file_type) || empty($file)) {
            throw new RunException('请输入要保存的文件内容');
        }

        $att = new \App\Models\Attachment();
        if ($user_id) $att->user_id = $user_id;
        $att->disk = $disk;
        $att->disk_path = date('Y/m/d');
        $att->file_class = $file_class;
        $save_name = Str::random(32);

        if ($file_type == 'file_content') {
            /**
             * @var array{
             *     "source_name": string,
             *     "content": mixed,
             *     "mime": string
             * } $file
             */

            $att->file_source_name = $file['source_name'] ?? '';
            $att->file_size = strlen($file['content']);
            $att->file_mime = $file['mime'] ?? '';
            // 处理扩展名
            $ext_arr = explode('.', $att->file_source_name);
            $att->file_extension = array_pop($ext_arr);
            $att->file_save_name = $save_name .'.'. $att->file_extension;
            Storage::disk($disk)->put($att->disk_path .'/'. $att->file_save_name, $file['content']);
        } else if ($file_type == 'file_path') {
            /**
             * @var array{
             *     "path": string,
             *     "move": false,
             * } $file
             */
            $_fn = explode('/', $file['path']);
            $att->file_source_name = array_pop($_fn);
            $att->file_size = filesize($file['path']);
            $att->file_mime = mime_content_type($file['path']);
            // 处理扩展名
            $ext_arr = explode('.', $att->file_source_name);
            $att->file_extension = array_pop($ext_arr);
            $att->file_save_name = $save_name .'.'. $att->file_extension;
            if (empty($file['move'])) {
                Storage::disk($disk)->copy($file['path'], $att->disk_path .'/'. $att->file_save_name);
            } else {
                Storage::disk($disk)->move($file['path'], $att->disk_path .'/'. $att->file_save_name);
            }
        } else if ($file_type == 'upload_file') {
            /** @var UploadedFile $file */
            $att->file_source_name = $file->getClientOriginalName();
            $att->file_size = $file->getSize();
            $att->file_mime = $file->getClientMimeType();
            $att->file_extension = $file->getClientOriginalExtension();
            $att->file_save_name = $save_name .'.'. $att->file_extension;
            $file->storeAs($att->disk_path, $att->file_save_name, ['disk' => $att->disk]);
        }

        $att->save();
        return $att;
    }
}
