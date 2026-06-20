<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class StorybookVideoController extends Controller
{
    public function uploadBgm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bgm' => 'required|file|max:102400',
        ]);

        $file = $request->file('bgm');
        if (!$file || !$file->isValid()) {
            return response()->json(['code' => 422, 'msg' => 'BGM 上传失败。'], 422);
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: 'mp3');
        if (!in_array($extension, ['mp3', 'wav', 'm4a', 'aac', 'ogg'], true)) {
            return response()->json(['code' => 422, 'msg' => 'BGM 仅支持 mp3、wav、m4a、aac、ogg。'], 422);
        }

        $dir = public_path('uploads/audios/storybook/'.(int) $request->user()->id);
        File::ensureDirectoryExists($dir);

        $fileName = Carbon::now()->format('Ymd_His').'_'.Str::lower(Str::random(8)).'.'.$extension;
        $file->move($dir, $fileName);

        return response()->json([
            'code' => 200,
            'msg' => 'success',
            'data' => [
                'url' => $request->getSchemeAndHttpHost().'/uploads/audios/storybook/'.(int) $request->user()->id.'/'.$fileName,
                'name' => $file->getClientOriginalName(),
                'size' => File::size($dir.DIRECTORY_SEPARATOR.$fileName),
            ],
        ]);
    }

    public function assemble(Request $request): JsonResponse
    {
        @set_time_limit(900);

        $payload = $this->decodePayload($request);
        $shots = $payload['shots'] ?? [];
        if (!is_array($shots) || count($shots) === 0) {
            return response()->json(['code' => 422, 'msg' => '请先生成并确认分镜图片。'], 422);
        }

        if (count($shots) > 80) {
            return response()->json(['code' => 422, 'msg' => '单条视频最多支持 80 个镜头。'], 422);
        }

        $uuid = (string) Str::uuid();
        $workDir = storage_path('app/storybook-videos/'.(int) $request->user()->id.'/'.$uuid);
        $publicDir = public_path('uploads/videos/storybook');
        File::ensureDirectoryExists($workDir);
        File::ensureDirectoryExists($publicDir);

        try {
            $preparedShots = $this->prepareImages($shots, $workDir);
            $voiceFiles = [];

            if ((bool) ($payload['use_tts'] ?? true)) {
                $voiceId = trim((string) ($payload['voice_id'] ?? ''));
                if ($voiceId === '') {
                    throw new RuntimeException('已勾选配音，但没有填写音色 ID。');
                }
                $voiceFiles = $this->synthesizeShotAudios($preparedShots, $voiceId, $workDir);
                $this->applyAudioDurations(
                    $preparedShots,
                    $voiceFiles,
                    (float) ($payload['title_pause'] ?? 1),
                    (float) ($payload['sentence_pause'] ?? 0.5),
                );
            }

            $bgmPath = $this->storeBgm($request, $workDir, (bool) ($payload['bgm_expected'] ?? false));
            $silentVideo = $workDir.DIRECTORY_SEPARATOR.'silent.mp4';
            $subtitles = $workDir.DIRECTORY_SEPARATOR.'subtitles.ass';

            $this->writeConcatFile($preparedShots, $workDir.DIRECTORY_SEPARATOR.'images.ffconcat');
            $this->writeAssSubtitles($preparedShots, $subtitles, (int) ($payload['subtitle_opacity'] ?? 70), $payload);
            $this->renderSilentVideo($workDir, $silentVideo, $subtitles);

            $voiceTrack = '';
            if (count($voiceFiles) > 0) {
                $voiceTrack = $workDir.DIRECTORY_SEPARATOR.'voice_track.mp3';
                $this->renderVoiceTrack(
                    $voiceFiles,
                    $voiceTrack,
                    (float) ($payload['title_pause'] ?? 1),
                    (float) ($payload['sentence_pause'] ?? 0.5),
                    $workDir,
                    $preparedShots
                );
            }

            $fileName = 'storybook-'.$uuid.'.mp4';
            $output = $publicDir.DIRECTORY_SEPARATOR.$fileName;
            $this->muxAudio($silentVideo, $output, $voiceTrack, $bgmPath, ((int) ($payload['bgm_volume'] ?? 75)) / 100);

            return response()->json([
                'code' => 200,
                'msg' => 'success',
                'data' => [
                    'url' => $request->getSchemeAndHttpHost().'/uploads/videos/storybook/'.$fileName,
                    'shots' => count($preparedShots),
                    'duration' => round(array_sum(array_column($preparedShots, 'duration')), 1),
                    'used_tts' => count($voiceFiles) > 0,
                    'used_bgm' => $bgmPath !== '',
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json(['code' => 500, 'msg' => $this->formatAssembleError($e)], 500);
        }
    }

    private function decodePayload(Request $request): array
    {
        $raw = $request->input('payload');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return $request->all();
    }

    private function prepareImages(array $shots, string $workDir): array
    {
        $prepared = [];

        foreach (array_values($shots) as $index => $shot) {
            $imageUrl = trim((string) ($shot['image_url'] ?? $shot['imageUrl'] ?? ''));
            if ($imageUrl === '') {
                throw new RuntimeException('镜头 '.($index + 1).' 缺少已确认图片。');
            }

            $imagePath = $workDir.DIRECTORY_SEPARATOR.sprintf('shot_%03d.png', $index + 1);
            File::put($imagePath, $this->readImageBytes($imageUrl));

            $duration = (float) ($shot['duration'] ?? 4);
            $prepared[] = [
                'index' => $index + 1,
                'kind' => trim((string) ($shot['kind'] ?? 'story')),
                'image_path' => $imagePath,
                'english' => trim((string) ($shot['english'] ?? '')),
                'chinese' => trim((string) ($shot['chinese'] ?? '')),
                'duration' => max(1.5, min(12, $duration)),
            ];
        }

        return $prepared;
    }

    private function readImageBytes(string $source): string
    {
        if (str_starts_with($source, 'data:image/')) {
            [$meta, $body] = explode(',', $source, 2) + ['', ''];
            if ($body === '') {
                throw new RuntimeException('图片数据格式不正确。');
            }
            $decoded = base64_decode($body, true);
            if ($decoded === false) {
                throw new RuntimeException('图片 Base64 解析失败。');
            }
            return $decoded;
        }

        if (str_starts_with($source, '/uploads/')) {
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $source), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) {
                return (string) File::get($localPath);
            }
        }

        if (!preg_match('/^https?:\/\//i', $source)) {
            throw new RuntimeException('图片地址必须是 http(s)、/uploads 本地地址或 data URL。');
        }

        $response = Http::timeout(120)->get($source);
        if (!$response->successful() || $response->body() === '') {
            throw new RuntimeException('图片下载失败，请重新生成或换一张图。');
        }

        return $response->body();
    }

    private function synthesizeShotAudios(array $shots, string $voiceId, string $workDir): array
    {
        if ($this->voiceApiKey() === '') {
            throw new RuntimeException('音色服务未配置，无法生成朗读音频。');
        }

        $files = [];
        foreach ($shots as $shot) {
            if (($shot['kind'] ?? '') === 'opening') {
                $files[] = '';
                continue;
            }

            $text = trim((string) $shot['english']);
            if ($text === '') {
                $files[] = '';
                continue;
            }

            $response = $this->voiceHttp()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'model' => (string) config('voice_clone.tts_model', 's2-pro'),
                ])
                ->post($this->voiceUrl((string) config('voice_clone.tts_path', '/v1/tts')), [
                    'text' => $text,
                    'reference_id' => $voiceId,
                    'temperature' => 0.7,
                    'top_p' => 0.7,
                    'prosody' => [
                        'speed' => 1,
                        'volume' => 0,
                        'normalize_loudness' => true,
                    ],
                    'chunk_length' => 300,
                    'normalize' => true,
                    'format' => 'mp3',
                    'sample_rate' => 44100,
                    'mp3_bitrate' => 128,
                    'latency' => 'balanced',
                    'max_new_tokens' => 1024,
                    'repetition_penalty' => 1.2,
                    'min_chunk_length' => 50,
                    'condition_on_previous_chunks' => true,
                    'early_stop_threshold' => 1,
                ]);

            $contentType = (string) $response->header('Content-Type', '');
            if (!$response->successful() || str_contains($contentType, 'application/json') || $response->body() === '') {
                $message = $response->json('message') ?: $response->json('error.message') ?: '音色朗读生成失败，请检查 Fish Audio 网络或代理配置。';
                throw new RuntimeException((string) $message);
            }

            $path = $workDir.DIRECTORY_SEPARATOR.sprintf('voice_%03d.mp3', (int) $shot['index']);
            File::put($path, $response->body());
            $files[] = $path;
        }

        return $files;
    }

    private function applyAudioDurations(array &$shots, array $voiceFiles, float $titlePause, float $sentencePause): void
    {
        foreach ($shots as $index => &$shot) {
            if (empty($voiceFiles[$index])) {
                continue;
            }

            $pause = $index === 0 ? $titlePause : $sentencePause;
            $shot['duration'] = max(1.5, $this->probeDuration($voiceFiles[$index]) + max(0, $pause));
        }
    }

    private function storeBgm(Request $request, string $workDir, bool $expected = false): string
    {
        $payload = $this->decodePayload($request);

        if (!$request->hasFile('bgm')) {
            $bgmUrl = trim((string) ($payload['bgm_url'] ?? ''));
            if ($bgmUrl !== '') {
                $extension = strtolower(pathinfo(parse_url($bgmUrl, PHP_URL_PATH) ?: 'bgm.mp3', PATHINFO_EXTENSION) ?: 'mp3');
                if (!in_array($extension, ['mp3', 'wav', 'm4a', 'aac', 'ogg'], true)) {
                    $extension = 'mp3';
                }
                $path = $workDir.DIRECTORY_SEPARATOR.'bgm.'.$extension;
                File::put($path, $this->readAudioBytes($bgmUrl));

                return $path;
            }

            if ($expected) {
                throw new RuntimeException('你已选择 BGM，但本次请求没有收到音频文件。请重新选择 BGM 后再组装。');
            }
            return '';
        }

        $file = $request->file('bgm');
        if (!$file || !$file->isValid()) {
            throw new RuntimeException('BGM 上传失败。');
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: 'mp3');
        if (!in_array($extension, ['mp3', 'wav', 'm4a', 'aac', 'ogg'], true)) {
            throw new RuntimeException('BGM 仅支持 mp3、wav、m4a、aac、ogg。');
        }

        $path = $workDir.DIRECTORY_SEPARATOR.'bgm.'.$extension;
        File::copy((string) $file->getRealPath(), $path);

        return $path;
    }

    private function readAudioBytes(string $source): string
    {
        if (str_starts_with($source, '/uploads/')) {
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $source), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) {
                return (string) File::get($localPath);
            }
        }

        $appUrl = rtrim((string) config('app.url'), '/');
        if ($appUrl !== '' && str_starts_with($source, $appUrl.'/uploads/')) {
            $path = parse_url($source, PHP_URL_PATH) ?: '';
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) {
                return (string) File::get($localPath);
            }
        }

        if (!preg_match('/^https?:\/\//i', $source)) {
            throw new RuntimeException('BGM 地址必须是 http(s) 或 /uploads 本地地址。');
        }

        $urlPath = parse_url($source, PHP_URL_PATH) ?: '';
        if (str_starts_with($urlPath, '/uploads/')) {
            $localPath = public_path(ltrim(str_replace('/', DIRECTORY_SEPARATOR, $urlPath), DIRECTORY_SEPARATOR));
            if (File::exists($localPath)) {
                return (string) File::get($localPath);
            }
        }

        $response = Http::timeout(120)->get($source);
        if (!$response->successful() || $response->body() === '') {
            throw new RuntimeException('BGM 下载失败，请重新上传。');
        }

        return $response->body();
    }

    private function writeConcatFile(array $shots, string $path): void
    {
        $lines = ["ffconcat version 1.0"];
        foreach ($shots as $shot) {
            $lines[] = "file '".$this->ffconcatPath((string) $shot['image_path'])."'";
            $lines[] = 'duration '.number_format((float) $shot['duration'], 3, '.', '');
        }

        $last = end($shots);
        if ($last) {
            $lines[] = "file '".$this->ffconcatPath((string) $last['image_path'])."'";
        }

        File::put($path, implode("\n", $lines)."\n");
    }

    private function writeAssSubtitles(array $shots, string $path, int $transparency, array $options = []): void
    {
        $transparency = max(0, min(95, $transparency));
        $alpha = $this->assAlphaFromTransparency($transparency);
        $titleBgAlpha = $this->assAlphaFromTransparency((int) ($options['opening_title_bg_opacity'] ?? 70));
        $titleSize = max(32, min(96, (int) ($options['opening_title_size'] ?? 64)));
        $titleColor = $this->assColor((string) ($options['opening_title_color'] ?? '#ffffff'));
        $titleAlignment = $this->titleAlignment((string) ($options['opening_title_position'] ?? 'center'));
        $white = '&H00FFFFFF&';
        $black = '&H00000000&';
        $transparentBlack = '&HFF000000&';
        $subtitleBoxColor = '&H'.$alpha.'000000&';
        $titleBackColor = '&H'.$titleBgAlpha.'000000&';
        $header = <<<ASS
[Script Info]
ScriptType: v4.00+
PlayResX: 1280
PlayResY: 720
ScaledBorderAndShadow: yes

[V4+ Styles]
Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding
Style: SubtitleBox,Microsoft YaHei,48,{$transparentBlack},{$transparentBlack},{$subtitleBoxColor},{$subtitleBoxColor},-1,0,0,0,100,100,0,0,3,1,0,2,40,40,96,1
Style: SubtitleText,Microsoft YaHei,48,{$white},{$white},{$black},{$transparentBlack},-1,0,0,0,100,100,0,0,1,2,0,2,40,40,96,1
Style: OpeningTitle,Microsoft YaHei,{$titleSize},{$titleColor},{$white},{$black},{$titleBackColor},-1,0,0,0,100,100,0,0,3,2,0,{$titleAlignment},80,80,120,1

[Events]
Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text
ASS;

        $events = [];
        if ((bool) ($options['opening_title_enabled'] ?? false)) {
            $openingTitle = $this->escapeAssText(trim((string) ($options['opening_title'] ?? '')));
            $openingSubtitle = $this->escapeAssText(trim((string) ($options['opening_title_subtitle'] ?? '')));
            if ($openingTitle !== '') {
                $titleDuration = max(1.2, min(8, (float) ($options['opening_title_duration'] ?? 3)));
                $titleEnd = $this->assTime(min($titleDuration, (float) ($shots[0]['duration'] ?? $titleDuration)));
                $titleText = $openingSubtitle === ''
                    ? $openingTitle
                    : $openingTitle.'\N{\fs'.max(24, (int) round($titleSize * 0.52)).'}'.$openingSubtitle;
                $events[] = "Dialogue: 1,0:00:00.00,{$titleEnd},OpeningTitle,,0,0,0,,{$titleText}";
            }
        }

        $cursor = 0.0;
        foreach ($shots as $shot) {
            $start = $this->assTime($cursor);
            $cursor += (float) $shot['duration'];
            $end = $this->assTime($cursor);
            if (($shot['kind'] ?? '') === 'opening') {
                continue;
            }

            $english = $this->escapeAssText((string) $shot['english']);
            $chinese = $this->escapeAssText((string) $shot['chinese']);
            $text = '{\fs52}'.$english.'\N{\fs36}'.$chinese;
            $events[] = "Dialogue: 0,{$start},{$end},SubtitleBox,,0,0,0,,{$text}";
            $events[] = "Dialogue: 1,{$start},{$end},SubtitleText,,0,0,0,,{$text}";
        }

        File::put($path, $header."\n".implode("\n", $events)."\n");
    }

    private function renderSilentVideo(string $workDir, string $output, string $subtitles): void
    {
        $subtitleFilter = 'subtitles='.basename($subtitles);
        $vf = "scale=1280:720:force_original_aspect_ratio=increase,crop=1280:720,{$subtitleFilter},format=yuv420p";

        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-f', 'concat',
            '-safe', '0',
            '-i', $workDir.DIRECTORY_SEPARATOR.'images.ffconcat',
            '-vf', $vf,
            '-r', '30',
            '-pix_fmt', 'yuv420p',
            '-movflags', '+faststart',
            $output,
        ], $workDir);
    }

    private function renderVoiceTrack(array $voiceFiles, string $output, float $titlePause, float $sentencePause, string $workDir, array $shots): void
    {
        $listPath = $workDir.DIRECTORY_SEPARATOR.'voice.ffconcat';
        $lines = ["ffconcat version 1.0"];
        foreach ($voiceFiles as $index => $file) {
            if ($file !== '') {
                $lines[] = "file '".$this->ffconcatPath($file)."'";
                $pause = $index === 0 ? $titlePause : $sentencePause;
                if ($pause > 0) {
                    $silence = $this->makeSilence($workDir, $index, $pause);
                    $lines[] = "file '".$this->ffconcatPath($silence)."'";
                }
                continue;
            }

            $duration = (float) ($shots[$index]['duration'] ?? 0);
            if ($duration > 0) {
                $silence = $this->makeSilence($workDir, $index, $duration);
                $lines[] = "file '".$this->ffconcatPath($silence)."'";
            }
        }
        File::put($listPath, implode("\n", $lines)."\n");

        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-f', 'concat',
            '-safe', '0',
            '-i', $listPath,
            '-c:a', 'libmp3lame',
            '-b:a', '128k',
            $output,
        ], $workDir);
    }

    private function makeSilence(string $workDir, int $index, float $duration): string
    {
        $path = $workDir.DIRECTORY_SEPARATOR.sprintf('silence_%03d.mp3', $index + 1);
        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-f', 'lavfi',
            '-i', 'anullsrc=r=44100:cl=mono',
            '-t', number_format($duration, 3, '.', ''),
            '-c:a', 'libmp3lame',
            '-b:a', '128k',
            $path,
        ], $workDir);

        return $path;
    }

    private function muxAudio(string $video, string $output, string $voiceTrack, string $bgmPath, float $bgmVolume): void
    {
        if ($voiceTrack === '' && $bgmPath === '') {
            File::copy($video, $output);
            return;
        }

        if ($voiceTrack !== '' && $bgmPath !== '') {
            $this->runProcess([
                $this->ffmpegBinary(),
                '-y',
                '-i', $video,
                '-i', $voiceTrack,
                '-stream_loop', '-1',
                '-i', $bgmPath,
                '-filter_complex', '[1:a]volume=1.0[a1];[2:a]volume='.number_format($bgmVolume, 2, '.', '').'[a2];[a1][a2]amix=inputs=2:duration=first:dropout_transition=2[a]',
                '-map', '0:v:0',
                '-map', '[a]',
                '-c:v', 'copy',
                '-c:a', 'aac',
                '-b:a', '192k',
                '-shortest',
                '-movflags', '+faststart',
                $output,
            ]);
            return;
        }

        if ($voiceTrack !== '') {
            $this->runProcess([
                $this->ffmpegBinary(),
                '-y',
                '-i', $video,
                '-i', $voiceTrack,
                '-map', '0:v:0',
                '-map', '1:a:0',
                '-c:v', 'copy',
                '-c:a', 'aac',
                '-b:a', '192k',
                '-shortest',
                '-movflags', '+faststart',
                $output,
            ]);
            return;
        }

        $this->runProcess([
            $this->ffmpegBinary(),
            '-y',
            '-i', $video,
            '-stream_loop', '-1',
            '-i', $bgmPath,
            '-filter_complex', '[1:a]volume='.number_format($bgmVolume, 2, '.', '').'[a]',
            '-map', '0:v:0',
            '-map', '[a]',
            '-c:v', 'copy',
            '-c:a', 'aac',
            '-b:a', '192k',
            '-shortest',
            '-movflags', '+faststart',
            $output,
        ]);
    }

    private function probeDuration(string $path): float
    {
        $process = new Process([
            $this->ffprobeBinary(),
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $path,
        ]);
        $process->run();

        if (!$process->isSuccessful()) {
            return 3.5;
        }

        return max(0.5, (float) trim($process->getOutput()));
    }

    private function runProcess(array $command, ?string $cwd = null): void
    {
        $process = new Process($command, $cwd);
        $process->setTimeout(900);
        $process->run();

        if (!$process->isSuccessful()) {
            $error = trim($process->getErrorOutput()) ?: trim($process->getOutput()) ?: '命令没有返回错误详情。';
            throw new RuntimeException('视频合成失败：'.$this->commandName($command).' 执行失败。详情：'.$error);
        }
    }

    private function ffmpegBinary(): string
    {
        return $this->mediaBinary('ffmpeg');
    }

    private function ffprobeBinary(): string
    {
        return $this->mediaBinary('ffprobe');
    }

    private function mediaBinary(string $name): string
    {
        $configured = trim((string) env(strtoupper($name).'_BINARY', ''));
        if ($configured !== '' && is_executable($configured)) {
            return $configured;
        }

        foreach (['/usr/local/bin/'.$name, '/usr/bin/'.$name, '/bin/'.$name] as $candidate) {
            if (is_executable($candidate)) {
                return $candidate;
            }
        }

        return $name;
    }

    private function commandName(array $command): string
    {
        return basename((string) ($command[0] ?? 'command'));
    }

    private function formatAssembleError(Throwable $e): string
    {
        $message = trim($e->getMessage());
        if ($message === '') {
            $message = '未知错误。';
        }

        if (str_starts_with($message, '视频合成失败')) {
            return $message;
        }

        return '视频合成失败：'.$message;
    }

    private function voiceApiKey(): string
    {
        return trim((string) config('voice_clone.api_key', ''));
    }

    private function voiceHttp(): PendingRequest
    {
        $request = Http::connectTimeout((int) config('voice_clone.connect_timeout', 60))
            ->timeout((int) config('voice_clone.timeout', 300))
            ->withToken($this->voiceApiKey());

        $proxy = trim((string) config('voice_clone.proxy', ''));
        if ($proxy !== '') {
            $request = $request->withOptions(['proxy' => $proxy]);
        }

        return $request;
    }

    private function voiceUrl(string $path): string
    {
        return rtrim((string) config('voice_clone.base_url', 'https://api.fish.audio'), '/').'/'.ltrim($path, '/');
    }

    private function ffconcatPath(string $path): string
    {
        return str_replace("'", "'\\''", str_replace('\\', '/', $path));
    }

    private function filterPath(string $path): string
    {
        return str_replace(
            [':', '\\', "'"],
            ['\\:', '/', "\\'"],
            $path
        );
    }

    private function assTime(float $seconds): string
    {
        $hours = (int) floor($seconds / 3600);
        $minutes = (int) floor(($seconds % 3600) / 60);
        $secs = (int) floor($seconds % 60);
        $centis = (int) floor(($seconds - floor($seconds)) * 100);

        return sprintf('%d:%02d:%02d.%02d', $hours, $minutes, $secs, $centis);
    }

    private function assAlphaFromTransparency(int $transparency): string
    {
        $transparency = max(0, min(100, $transparency));

        return strtoupper(str_pad(dechex((int) round(($transparency / 100) * 255)), 2, '0', STR_PAD_LEFT));
    }

    private function assColor(string $hex): string
    {
        $hex = ltrim(trim($hex), '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            $hex = 'ffffff';
        }

        $red = substr($hex, 0, 2);
        $green = substr($hex, 2, 2);
        $blue = substr($hex, 4, 2);

        return '&H00'.$blue.$green.$red.'&';
    }

    private function titleAlignment(string $position): int
    {
        return match ($position) {
            'top' => 8,
            'bottom' => 2,
            default => 5,
        };
    }

    private function escapeAssText(string $text): string
    {
        return str_replace(["\r", "\n", '{', '}'], [' ', ' ', '\{', '\}'], $text);
    }
}
