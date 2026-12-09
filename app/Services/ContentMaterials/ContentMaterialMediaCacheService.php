<?php

namespace App\Services\ContentMaterials;

use App\Models\ContentMaterial;
use App\Services\ContentSources\DouyinMediaUrlSelector;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;

class ContentMaterialMediaCacheService
{
    public function __construct(
        private readonly ContentMaterialMediaResolverService $resolver,
        private readonly DouyinMediaUrlSelector $douyinMediaUrlSelector,
    ) {
    }

    public function directory(): string
    {
        return storage_path('app/content-material-preview');
    }

    public function path(ContentMaterial $material): string
    {
        return $this->directory().'/'.$material->id.'.mp4';
    }

    public function audioPath(ContentMaterial $material): string
    {
        return $this->directory().'/'.$material->id.'.mp3';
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

        return is_file($path) && filesize($path) > 1024 && $this->hasVideoStream($path);
    }

    public function isAudioCached(ContentMaterial $material): bool
    {
        $path = $this->audioPath($material);

        return is_file($path) && filesize($path) > 256;
    }

    public function cacheAudio(ContentMaterial $material): void
    {
        if ($this->isAudioCached($material)) {
            return;
        }

        if (!$this->isCached($material)) {
            $this->cache($material);
        }

        $this->ensureDirectory();
        $temporaryPath = $this->audioPath($material).'.'.uniqid('', true).'.part';
        $process = new Process([
            'ffmpeg', '-y', '-i', $this->path($material), '-vn', '-codec:a', 'libmp3lame',
            '-q:a', '2', '-f', 'mp3', $temporaryPath,
        ]);
        $process->setTimeout(180)->run();

        if (!$process->isSuccessful() || !is_file($temporaryPath) || filesize($temporaryPath) < 256) {
            @unlink($temporaryPath);
            throw new RuntimeException('视频音频暂时无法提取，请稍后重试。');
        }

        rename($temporaryPath, $this->audioPath($material));
    }

    public function status(ContentMaterial $material): array
    {
        if ($this->isCached($material) && $this->hasVideoFirst($this->path($material))) {
            return ['status' => 'ready', 'message' => null];
        }

        $lockPath = $this->lockPath($material);
        if (is_file($lockPath) && filemtime($lockPath) > time() - 300) {
            return ['status' => 'processing', 'message' => '视频正在缓存，请稍后预览。'];
        }

        if (is_file($lockPath)) {
            @unlink($lockPath);
            return ['status' => 'missing', 'message' => '上次缓存任务未完成，请重新缓存。'];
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

        if ($this->isCached($material) && $this->hasVideoFirst($this->path($material))) {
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

            if ($this->isCached($material) && $this->hasVideoFirst($this->path($material))) {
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

            if (!$this->isCached($material)) $this->downloadFromCandidates($material, $temporaryPath, $path);
            $this->putVideoFirst($path);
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

    private function hasVideoFirst(string $path): bool
    {
        $process = new Process(['ffprobe', '-v', 'error', '-show_entries', 'stream=codec_type', '-of', 'csv=p=0', $path]);
        $process->setTimeout(20)->run();
        return $process->isSuccessful() && trim(explode("\n", trim($process->getOutput()))[0] ?? '') === 'video';
    }

    private function putVideoFirst(string $path): void
    {
        if ($this->hasVideoFirst($path)) return;
        $temporary = $path.'.'.uniqid('', true).'.remux.mp4';
        try {
            $process = new Process(['ffmpeg', '-nostdin', '-y', '-i', $path, '-map', '0:v:0', '-map', '0:a?', '-c', 'copy', '-movflags', '+faststart', '-f', 'mp4', $temporary]);
            $process->setTimeout(180)->run();
            if (!$process->isSuccessful() || !$this->hasVideoStream($temporary) || !$this->hasVideoFirst($temporary)) {
                throw new RuntimeException('视频格式处理失败，请稍后重试。');
            }
            if (!rename($temporary, $path)) throw new RuntimeException('视频保存失败，请稍后重试。');
        } finally {
            if (is_file($temporary)) @unlink($temporary);
        }
    }

    private function downloadFromCandidates(ContentMaterial $material, string $temporaryPath, string $path): void
    {
        $lastException = null;

        foreach ($this->candidateUrls($material) as $index => $url) {
            $candidatePath = $temporaryPath.'.'.$index;
            @unlink($candidatePath);

            try {
                $response = Http::connectTimeout(8)
                    ->timeout(45)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126 Safari/537.36',
                        'Referer' => $material->source_platform === 'douyin' ? 'https://www.douyin.com/' : (string) $material->source_url,
                    ])
                    ->sink($candidatePath)
                    ->get($url);

                if (!$response->successful() || !is_file($candidatePath) || filesize($candidatePath) < 1024) {
                    throw new RuntimeException('视频地址暂时无法缓存，可能是平台临时地址已过期。');
                }

                if (!$this->hasVideoStream($candidatePath)) {
                    throw new RuntimeException('该地址只包含音频，没有可下载的视频画面。');
                }

                @unlink($path);
                rename($candidatePath, $path);
                if ($url !== $material->media_url) {
                    $material->forceFill(['media_url' => $url])->save();
                }
                return;
            } catch (\Throwable $exception) {
                $lastException = $exception;
                unset($response);
                @unlink($candidatePath);
            }
        }

        throw $lastException ?: new RuntimeException('视频地址暂时无法缓存，可能是平台临时地址已过期。');
    }

    private function hasVideoStream(string $path): bool
    {
        $process = new Process([
            'ffprobe', '-v', 'error', '-select_streams', 'v:0',
            '-show_entries', 'stream=codec_name,codec_type', '-of', 'json', $path,
        ]);
        $process->setTimeout(20)->run();

        if (!$process->isSuccessful()) {
            return false;
        }

        $stream = json_decode($process->getOutput(), true)['streams'][0] ?? [];

        // Downloads must play in browsers and ordinary editors. ByteDance's bvc2
        // stream is reported as video but has no public decoder, so it is unusable.
        return ($stream['codec_type'] ?? null) === 'video'
            && ($stream['codec_name'] ?? null) === 'h264';
    }

    private function candidateUrls(ContentMaterial $material): array
    {
        $urls = [];
        if (filled($material->media_url)) {
            $urls[] = (string) $material->media_url;
        }

        if ($material->source_platform === 'douyin' && is_array($material->source_payload)) {
            foreach ($this->douyinMediaUrlSelector->preferredPreviewUrls($material->source_payload) as $url) {
                $urls[] = $url;
            }

            foreach ($this->douyinMediaUrlSelector->candidates($material->source_payload) as $candidate) {
                if (is_string($candidate['url'] ?? null) && $candidate['url'] !== '') {
                    $urls[] = $candidate['url'];
                }
            }
        }

        return array_slice(array_values(array_unique($urls)), 0, 8);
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
