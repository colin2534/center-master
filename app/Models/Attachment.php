<?php
namespace App\Models;
use App\Exceptions\RunException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use \Illuminate\Support\Str;
use \Illuminate\Http\UploadedFile;

class Attachment extends Model
{
    protected $casts = [
        'ext_video_info' => 'json',
    ];
    protected $attributes = [
        'ext_video_info' => '[]'
    ];

    /** @var array[] 预设的可接受后缀名 */
    const ACCEPT_FILE = [
        'video' => ['mp4', 'avi', 'wmv', '3gp', 'mov', 'm4v', 'mkv', 'flv', 'vob'],
        'image' => ['jpg','jpeg','bmg','png'],
        'audio' => ['wav','m4a','mp3','ogg','aac','flac'],
    ];

    /** @var string 公开文件存储 */
    const DISK_DEFAULT = 'public';
    /** @var string 公开图片存储 */
    const DISK_IMAGE = 'image';
    /** @var string 公开视频文件 */
    const DISK_VIDEO = 'video';
    /** @var string 公开音频文件 */
    const DISK_AUDIO  = 'audio';
    /** @var string 公开临时存储 */
    const DISK_TMP = 'tmp';
    /** @var string 非公开文件存储位置 */
    const DISK_LOCAL = 'local';

    /** @var string[] 所有已配置的disk */
    const ALL_DISK = [
        self::DISK_DEFAULT,
        self::DISK_IMAGE,
        self::DISK_VIDEO,
        self::DISK_AUDIO,
        self::DISK_TMP,
        self::DISK_LOCAL,
    ];

    /** @var string[] 存储路径前缀 */
    const DISK_PATH_PREFIX = [
        self::DISK_DEFAULT => 'uploads/files',
        self::DISK_IMAGE => 'uploads/images',
        self::DISK_VIDEO => 'uploads/videos',
        self::DISK_AUDIO => 'uploads/audios',
        self::DISK_TMP => 'uploads/tmp',
        self::DISK_LOCAL => '',
    ];

    /** @var string 默认文件类型 */
    const CLASS_DEFAULT = 'default';
    /** @var string 图片文件 */
    const CLASS_IMAGE = 'image';
    /** @var string 音频文件 */
    const CLASS_AUDIO = 'audio';
    /** @var string 视频文件 */
    const CLASS_VIDEO = 'video';
    /** @var string 临时文件 */
    const CLASS_TMP = 'tmp';
    /** @var string[] 所有可用的文件类型 */
    const All_FILE_CLASS = [
        self::CLASS_DEFAULT,
        self::CLASS_IMAGE,
        self::CLASS_AUDIO,
        self::CLASS_VIDEO,
        self::CLASS_TMP,
    ];

    public static function isImage(UploadedFile $file): bool{
        return Str::startsWith($file->getClientMimeType(), 'image/');
    }
    public static function isVideo(UploadedFile $file): bool{
        return Str::startsWith($file->getClientMimeType(), 'video/');
    }
    public static function isAudio(UploadedFile $file): bool{
        return Str::startsWith($file->getClientMimeType(), 'audio/');
    }

    /**
     * 删除附件文件
     * @throws RunException
     */
    public function deleteFile(): void
    {
        $disk = Storage::disk($this->disk);
        if ($this->type == self::CLASS_VIDEO) {
            if ($this->ext_video_transcode == 1) throw new RunException('视频文件转码中，无法删除');
            foreach ($this->ext_video_info as $k => $v)
                $disk->delete($this->disk_path.'/'.$v);
        }
        $disk->delete($this->disk_path.'/'.$this->file_save_name);
    }

    /**
     * 删除附件数据库记录并清除文件
     * @param int $fid
     * @return void
     * @throws RunException
     */
    public function deleteAttachment(int $fid=0)
    {
        $old_att = $fid ? self::find($fid) : $this;
        if ($old_att) {
            $old_att->deleteFile();
            $old_att->delete();
        }
    }

    /**
     * 获取用户可访问路径
     * @param boolean $full 是否返回带域名的完成路径，例如：http://xxxx.com/uploads/xxxxx.mp4
     * @return string
     */
    public function getPublicPath(bool $full=false): string {
        return ($full ? request()->getSchemeAndHttpHost() : '').'/'.self::DISK_PATH_PREFIX[$this->disk].'/'.$this->disk_path.'/'.$this->file_save_name;
    }
}
