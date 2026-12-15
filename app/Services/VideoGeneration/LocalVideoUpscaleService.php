<?php

namespace App\Services\VideoGeneration;

use App\Models\VideoUpscaleTask;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;

class LocalVideoUpscaleService
{
    public function run(VideoUpscaleTask $task): string
    {
        $workDir = storage_path('app/video-upscale-tasks/'.$task->public_id);
        $target = $task->target_resolution === '2K' ? '2K' : '1K';
        $outputDir = $workDir.DIRECTORY_SEPARATOR.$target;
        File::ensureDirectoryExists($outputDir);

        try {
            $input = $workDir.DIRECTORY_SEPARATOR.'source.mp4';
            File::put($input, $this->readVideoBytes($task->source_url));
            $script = base_path('..'.DIRECTORY_SEPARATOR.'ComfyUI-H3'.DIRECTORY_SEPARATOR.'tools'.DIRECTORY_SEPARATOR.'upscale-h3-to-2k.ps1');
            if (! File::exists($script)) $script = 'E:\\ComfyUI-H3\\tools\\upscale-h3-to-2k.ps1';
            if (! File::exists($script)) throw new RuntimeException('本机视频超分服务未安装。');

            $process = new Process(['powershell', '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', $script, '-InputPath', $input, '-OutputDirectory', $outputDir, '-TargetResolution', $target]);
            $process->setTimeout(1800);
            $process->run();
            $suffix = '_'.strtolower($target).'.mp4';
            $result = collect(File::files($outputDir))->first(fn ($file) => str_ends_with(strtolower($file->getFilename()), $suffix));
            if (! $process->isSuccessful() || ! $result) {
                $detail = $this->validUtf8(trim($process->getErrorOutput()) ?: trim($process->getOutput()));
                throw new RuntimeException('分镜超分失败。'.($detail !== '' ? ' '.$detail : ''));
            }

            $publicDir = public_path('uploads/videos/storybook/upscaled/'.$task->user_id);
            File::ensureDirectoryExists($publicDir);
            $fileName = 'upscale_'.$task->public_id.'_'.strtolower($target).'.mp4';
            File::copy($result->getPathname(), $publicDir.DIRECTORY_SEPARATOR.$fileName);

            return '/uploads/videos/storybook/upscaled/'.$task->user_id.'/'.$fileName;
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    private function readVideoBytes(string $source): string
    {
        $path = parse_url($source, PHP_URL_PATH) ?: $source;
        if (str_starts_with($path, '/uploads/')) {
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) return (string) File::get($localPath);
        }
        if (! preg_match('/^https?:\/\//i', $source)) throw new RuntimeException('视频地址必须是 http(s) 或 /uploads 路径。');
        $response = Http::timeout(300)->get($source);
        if (! $response->successful() || $response->body() === '') throw new RuntimeException('超分源视频下载失败。');
        return $response->body();
    }

    public function validUtf8(?string $value): string
    {
        $value = (string) $value;
        if ($value === '' || mb_check_encoding($value, 'UTF-8')) return $value;

        return mb_convert_encoding($value, 'UTF-8', 'GB18030');
    }
}
