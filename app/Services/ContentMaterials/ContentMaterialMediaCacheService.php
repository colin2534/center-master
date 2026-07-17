<?php

namespace App\Services\ContentMaterials;

use App\Models\ContentMaterial;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ContentMaterialMediaCacheService
{
    public function __construct(private readonly ContentMaterialMediaResolverService $resolver)
    {
    }

    public function directory(): string
    {
        return storage_path('app/content-material-preview');
    }

    public function path(ContentMaterial $material): string
    {
        return $this->directory().'/'.$material->id.'.mp4';
    }

    public function lockPath(ContentMaterial $material): string
    {
        return $this->path($material).'.lock';
    }

    public function errorPath(ContentMaterial $material): string
    {
        return $this->path($material).'.error';
    }

    public function isCached(ContentMaterial $material): bool
    {
        $path = $this->path($material);

        return is_file($path) && filesize($path) > 1024;
    }

    public function status(ContentMaterial $material): array
    {
        if ($this->isCached($material)) {
            return ['status' => 'ready', 'message' => null];
        }

        $lockPath = $this->lockPath($material);
        if (is_file($lockPath) && filemtime($lockPath) > time() - 300) {
            return ['status' => 'processing', 'message' => '视频正在缓存，请稍后预览。'];
        }

        $errorPath = $this->errorPath($material);
        if (is_file($errorPath)) {
            $message = trim((string) file_get_contents($errorPath));
            return ['status' => 'failed', 'message' => $message ?: '视频缓存失败，请稍后重试。'];
        }

        return [
            'status' => 'missing',
            'message' => filled($material->media_url) ? '视频尚未缓存。' : '当前素材没有可用视频地址。',
        ];
    }

    public function markProcessing(ContentMaterial $material): void
    {
        $this->ensureDirectory();
        $this->prepareWritableFile($this->lockPath($material));

        if (@file_put_contents($this->lockPath($material), (string) time()) === false) {
            throw new RuntimeException('视频缓存任务暂时无法启动，请稍后重试。');
        }

        @unlink($this->errorPath($material));
    }

    public function cache(ContentMaterial $material): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $material = $this->resolver->resolve($material);

        if (!$material->media_url) {
            throw new RuntimeException('当前素材没有可用视频地址。');
        }

        $this->ensureDirectory();

        if ($this->isCached($material)) {
            @unlink($this->errorPath($material));
            return;
        }

        $lockPath = $this->lockPath($material);
        $this->prepareWritableFile($lockPath);

        $lock = fopen($lockPath, 'c');
        if (!$lock) {
            throw new RuntimeException('视频缓存任务暂时无法启动，请稍后重试。');
        }

        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return;
            }

            if ($this->isCached($material)) {
                @unlink($this->errorPath($material));
                return;
            }

            ftruncate($lock, 0);
            rewind($lock);
            fwrite($lock, (string) time());
            fflush($lock);
            @unlink($this->errorPath($material));

            $path = $this->path($material);
            $temporaryPath = $path.'.'.uniqid('', true).'.part';

            try {
                $response = Http::connectTimeout(12)
                    ->timeout(180)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126 Safari/537.36',
                        'Referer' => $material->source_platform === 'douyin' ? 'https://www.douyin.com/' : (string) $material->source_url,
                    ])
                    ->sink($temporaryPath)
                    ->get($material->media_url);

                if (!$response->successful() || !is_file($temporaryPath) || filesize($temporaryPath) < 1024) {
                    @unlink($temporaryPath);
                    throw new RuntimeException('视频地址暂时无法缓存，可能是平台临时地址已过期。');
                }

                rename($temporaryPath, $path);
            } catch (\Throwable $exception) {
                @unlink($temporaryPath ?? '');
                throw $exception;
            }
        } catch (\Throwable $exception) {
            @file_put_contents($this->errorPath($material), $exception->getMessage());
            throw $exception;
        } finally {
            if (isset($lock) && is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            @unlink($lockPath);
        }
    }

    private function ensureDirectory(): void
    {
        $directory = $this->directory();

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('视频缓存目录暂时无法准备。');
        }

        if (!is_writable($directory)) {
            throw new RuntimeException('视频缓存目录暂无写入权限，请联系管理员处理。');
        }
    }

    private function prepareWritableFile(string $path): void
    {
        if (is_file($path) && !is_writable($path)) {
            @unlink($path);
        }
    }
}
