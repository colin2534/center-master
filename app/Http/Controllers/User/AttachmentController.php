<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;
use App\Models\Attachment;

/**
 * @deprecated 废弃接口，不得再用
 */
class AttachmentController extends Controller
{
    public function upload(Request $request)
    {
        try {
            $request->validate([
                'file' => 'required|file|max:5120',
            ]);

            $file = $request->file('file');

            // 验证是否为图片
            if (!Attachment::isImage($file)) {
                return response()->json(['code' => 400, 'msg' => '只能上传图片文件']);
            }

            // 🚨 关键修复：在移动文件之前，先把所需的信息读取出来保存！
            $ext = strtolower($file->getClientOriginalExtension());
            $fileSize = $file->getSize();                      // 提前获取大小
            $fileMime = $file->getClientMimeType();            // 提前获取 MIME 类型
            $fileOriginalName = $file->getClientOriginalName();// 提前获取原始文件名

            $name = Str::random(32) . '.' . $ext;
            $pathDir = date('Ym'); // 例如 202603

            $targetPath = public_path('uploads/images/' . $pathDir);
            if (!File::exists($targetPath)) {
                File::makeDirectory($targetPath, 0777, true, true);
            }

            // 1. 将文件移动到本地磁盘（移动后，原来的 $file 对象就不能调 getSize() 了）
            $file->move($targetPath, $name);

            // 2. 写入数据库
            $attachment = new Attachment();
            $attachment->user_id = $request->user() ? $request->user()->id : null;
            $attachment->disk = Attachment::DISK_IMAGE;
            $attachment->disk_path = $pathDir;
            $attachment->file_class = Attachment::CLASS_IMAGE;

            // 使用刚才提前保存的变量赋值
            $attachment->file_mime = $fileMime;
            $attachment->file_extension = $ext;
            $attachment->file_size = $fileSize;
            $attachment->file_save_name = $name;
            $attachment->file_source_name = $fileOriginalName;

            $attachment->ext_video_info = [];

            $attachment->save();

            // 3. 生成前端和 Coze 需要的完整 URL
            $fullUrl = request()->getSchemeAndHttpHost() . '/uploads/images/' . $pathDir . '/' . $name;

            return response()->json([
                'code' => 200,
                'msg'  => '上传成功',
                'data' => [
                    'url' => $fullUrl,
                    'attachment_id' => $attachment->id
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'msg' => '后端报错: ' . $e->getMessage() . ' (行号: ' . $e->getLine() . ')'
            ]);
        }
    }
}
