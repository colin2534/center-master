<?php

namespace App\Services\ContentSources;

use App\Models\ContentMaterial;
use App\Models\ContentSource;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

class MooreWechatContentSourceService
{
    public function resolveWechatAccount(string $keyword): array
    {
        $keyword = trim($keyword);
        if ($keyword === '') {
            throw new RuntimeException('请输入公众号名称。文章链接可作为单篇导入使用，但不一定能识别公众号账号。');
        }

        if (str_contains($keyword, 'mp.weixin.qq.com/s/')) {
            throw new RuntimeException('公众号文章短链接不能稳定识别公众号账号。请直接输入公众号名称搜索。');
        }

        $result = $this->run(['exporter-search', $keyword], 90);
        $accounts = is_array($result['accounts'] ?? null) ? $result['accounts'] : [];
        if (!$accounts) {
            throw new RuntimeException('没有搜索到公众号，请换用更完整的公众号名称。');
        }

        $exact = collect($accounts)->first(fn ($item) => ($item['nickname'] ?? '') === $keyword);
        $account = is_array($exact) ? $exact : $accounts[0];
        $fakeid = (string) ($account['fakeid'] ?? '');
        if ($fakeid === '') {
            throw new RuntimeException('搜索结果缺少公众号系统标识，请换一个公众号名称重试。');
        }

        return [
            'platform' => 'wechat',
            'external_id' => $fakeid,
            'name' => (string) ($account['nickname'] ?? $keyword),
            'avatar_url' => (string) ($account['avatar_url'] ?? ''),
            'description' => (string) ($account['description'] ?? ''),
            'resolve_source' => 'moore_exporter',
            'profile_data' => $account,
            'candidates' => $accounts,
        ];
    }

    public function sync(ContentSource $source, int $limit = 12): array
    {
        $fakeid = trim((string) $source->external_id);
        if ($fakeid === '') {
            throw new RuntimeException('公众号需要先通过名称识别后再同步。');
        }

        try {
            $account = $this->ensureAccount($source, $fakeid);
            $accountId = (int) ($account['id'] ?? 0);
            if ($accountId < 1) {
                throw new RuntimeException('公众号本地采集账号创建失败，请重新识别后再试。');
            }

            $this->run(['exporter-sync', '--account-id', (string) $accountId, '--limit', (string) min(max($limit, 1), 50)], 180);
            $articlesResponse = $this->run(['exporter-articles', '--account-id', (string) $accountId, '--limit', (string) min(max($limit, 1), 50)], 90);
            $articles = array_slice(is_array($articlesResponse['articles'] ?? null) ? $articlesResponse['articles'] : [], 0, min(max($limit, 1), 20));

            $download = $this->run(['exporter-download', '--account-id', (string) $accountId, '--latest', (string) min(max($limit, 1), 20)], 240);
            $downloaded = $this->downloadedContentMap((string) ($download['index'] ?? ''), (string) ($download['output_dir'] ?? ''));

            $persisted = $this->persist($source, $articles, $downloaded);
            $profile = [
                'name' => (string) ($account['nickname'] ?? $source->name),
                'external_id' => $fakeid,
                'avatar_url' => (string) ($account['avatar_url'] ?? $source->avatar_url),
                'profile_data' => [
                    'description' => (string) ($account['description'] ?? ''),
                    'moore_account_id' => $accountId,
                    'collector' => 'moore_exporter',
                ],
            ];

            $source->forceFill([
                'name' => $profile['name'] ?: $source->name,
                'external_id' => $fakeid,
                'avatar_url' => $profile['avatar_url'] ?: $source->avatar_url,
                'profile_data' => $profile['profile_data'],
                'config' => array_merge($source->config ?: [], ['moore_account_id' => $accountId]),
                'last_synced_at' => now(),
                'last_sync_status' => 'success',
                'last_sync_count' => $persisted['new_count'],
                'last_error' => null,
            ])->save();

            return [
                'count' => $persisted['new_count'],
                'new_count' => $persisted['new_count'],
                'updated_count' => $persisted['updated_count'],
                'fetched_count' => $persisted['fetched_count'],
                'auto_preview_material_ids' => [],
                'auto_transcription_material_ids' => [],
                'profile' => $profile,
                'source' => $source->fresh(),
            ];
        } catch (\Throwable $exception) {
            $message = $exception instanceof QueryException ? '公众号素材同步暂时未完成，请稍后重试。' : $exception->getMessage();
            $source->forceFill(['last_sync_status' => 'failed', 'last_error' => $message])->save();
            throw new RuntimeException($message, previous: $exception);
        }
    }

    private function ensureAccount(ContentSource $source, string $fakeid): array
    {
        $configuredId = (int) data_get($source->config ?: [], 'moore_account_id');
        if ($configuredId > 0) {
            return ['id' => $configuredId, 'fakeid' => $fakeid, 'nickname' => $source->name];
        }

        $result = $this->run(['exporter-add', '--fakeid', $fakeid, '--nickname', $source->name ?: '公众号'], 60);
        $account = is_array($result['account'] ?? null) ? $result['account'] : [];
        if (!$account) {
            throw new RuntimeException('公众号本地采集账号创建失败。');
        }

        return $account;
    }

    private function persist(ContentSource $source, array $items, array $downloaded): array
    {
        $fetchedCount = 0;
        $newCount = 0;
        $updatedCount = 0;

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $msgid = (string) ($item['msgid'] ?? $item['appmsgid'] ?? '');
            $idx = (string) ($item['idx'] ?? $item['itemidx'] ?? '');
            $url = (string) ($item['url'] ?? $item['link'] ?? '');
            $externalId = $msgid !== '' ? $msgid.($idx !== '' ? ':'.$idx : '') : ($url !== '' ? md5($url) : '');
            if ($externalId === '') {
                continue;
            }

            $fetchedCount++;
            $content = $downloaded[$externalId] ?? $downloaded[$url] ?? [];
            $markdown = trim((string) ($content['markdown'] ?? ''));
            $digest = trim((string) ($item['digest'] ?? ''));
            $originalText = $markdown !== '' ? $markdown : ($digest !== '' ? $digest : null);

            $incoming = [
                'user_id' => $source->user_id,
                'folder_id' => $source->folder_id,
                'content_source_id' => $source->id,
                'source_platform' => 'wechat',
                'source_method' => 'benchmark_account',
                'external_id' => $externalId,
                'source_url' => $url ?: null,
                'content_type' => 'image_text',
                'title' => (string) ($item['title'] ?? '未命名公众号文章'),
                'original_text' => $originalText,
                'author_name' => (string) ($item['author'] ?? $item['account_name'] ?? $source->name),
                'author_external_id' => $source->external_id,
                'author_avatar_url' => $source->avatar_url,
                'cover_url' => (string) ($item['cover_url'] ?? $item['cover'] ?? ''),
                'media_url' => null,
                'duration_seconds' => null,
                'hashtags' => [],
                'tags' => [],
                'metrics' => [],
                'source_payload' => array_filter([
                    'collector' => 'moore_exporter',
                    'article' => $item,
                    'download' => $content,
                ]),
                'published_at' => $this->date($item['publish_time'] ?? $item['create_time'] ?? null),
                'last_synced_at' => now(),
            ];

            $material = ContentMaterial::query()
                ->where('user_id', $source->user_id)
                ->where('source_platform', 'wechat')
                ->where('external_id', $externalId)
                ->first();

            if ($material) {
                $material->fill($incoming + ['folder_id' => $material->folder_id ?: $source->folder_id])->save();
                $updatedCount++;
            } else {
                ContentMaterial::query()->create($incoming + [
                    'status' => 'inbox',
                    'first_collected_at' => now(),
                ]);
                $newCount++;
            }
        }

        return [
            'new_count' => $newCount,
            'updated_count' => $updatedCount,
            'fetched_count' => $fetchedCount,
        ];
    }

    private function downloadedContentMap(string $indexPath, string $outputDir): array
    {
        if ($indexPath === '' || !File::exists($indexPath)) {
            return [];
        }

        $handle = fopen($indexPath, 'rb');
        if (!$handle) {
            return [];
        }

        $headers = fgetcsv($handle) ?: [];
        $map = [];
        while (($row = fgetcsv($handle)) !== false) {
            $record = array_combine($headers, array_pad($row, count($headers), ''));
            if (!is_array($record)) {
                continue;
            }

            $markdownPath = (string) ($record['markdown_path'] ?? '');
            $absoluteMarkdown = $markdownPath !== '' && !str_contains($markdownPath, ':')
                ? rtrim($outputDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $markdownPath)
                : $markdownPath;
            $markdown = File::exists($absoluteMarkdown) ? File::get($absoluteMarkdown) : '';

            $externalId = '';
            $msgid = (string) ($record['msgid'] ?? '');
            $idx = (string) ($record['idx'] ?? '');
            if ($msgid !== '') {
                $externalId = $msgid.($idx !== '' ? ':'.$idx : '');
            }

            $payload = [
                'markdown' => $markdown,
                'markdown_path' => $absoluteMarkdown,
                'image_dir' => (string) ($record['image_dir'] ?? ''),
                'image_count' => (int) ($record['image_count'] ?? 0),
                'status' => (string) ($record['status'] ?? ''),
                'downloaded_at' => (string) ($record['downloaded_at'] ?? ''),
            ];
            if ($externalId !== '') {
                $map[$externalId] = $payload;
            }
            if (!empty($record['source_url'])) {
                $map[(string) $record['source_url']] = $payload;
            }
        }
        fclose($handle);

        return $map;
    }

    private function run(array $arguments, int $timeout): array
    {
        $script = $this->scriptPath();
        $python = $this->pythonPath();
        $process = new Process(array_merge([$python, $script], $arguments));
        $process->setEnv(array_merge($_ENV, [
            'PYTHONIOENCODING' => 'utf-8',
            'PYTHONUTF8' => '1',
        ]));
        $process->setTimeout($timeout);
        $process->run();

        $output = trim($process->getOutput());
        $payload = json_decode($output, true);
        if (!is_array($payload)) {
            throw new RuntimeException('公众号采集助手返回异常，请检查本机 Moore 配置。');
        }
        if (!$process->isSuccessful() || ($payload['ok'] ?? false) !== true) {
            throw new RuntimeException((string) ($payload['error'] ?? '公众号采集助手执行失败。'));
        }

        return $payload;
    }

    private function scriptPath(): string
    {
        $dir = (string) config('services.moore_wechat.skill_dir');
        if ($dir === '') {
            $home = getenv('USERPROFILE') ?: getenv('HOME') ?: '';
            $dir = $home !== '' ? $home.DIRECTORY_SEPARATOR.'.codex'.DIRECTORY_SEPARATOR.'skills'.DIRECTORY_SEPARATOR.'moore-wechat-article-downloader' : '';
        }

        $script = $dir !== '' ? $dir.DIRECTORY_SEPARATOR.'scripts'.DIRECTORY_SEPARATOR.'wechat_exporter.py' : '';
        if ($script === '' || !File::exists($script)) {
            throw new RuntimeException('公众号采集助手未安装，请先安装 Moore 微信公众号采集工具。');
        }

        return $script;
    }

    private function pythonPath(): string
    {
        $configured = (string) config('services.moore_wechat.python');
        if ($configured !== '') {
            return $configured;
        }

        return PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3';
    }

    private function date(mixed $value): mixed
    {
        if (!$value) {
            return null;
        }
        if (is_numeric($value)) {
            return Carbon::createFromTimestamp((int) $value);
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
