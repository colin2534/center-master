<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

class BackgroundArtisan
{
    public function run(string $command, array $arguments = []): void
    {
        $parts = array_map('escapeshellarg', array_merge([
            $this->phpCliBinary(),
            base_path('artisan'),
            $command,
        ], $arguments));

        if (DIRECTORY_SEPARATOR === '\\') {
            pclose(popen('start /B "" '.implode(' ', $parts).' > NUL 2>&1', 'r'));
            return;
        }

        $log = storage_path('logs/background-artisan.log');
        $shell = 'nohup '.implode(' ', $parts).' >> '.escapeshellarg($log).' 2>&1 &';
        $process = Process::fromShellCommandline($shell);
        $process->setTimeout(10)->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException('后台任务暂时无法启动，请稍后重试。');
        }
    }

    private function phpCliBinary(): string
    {
        $candidates = array_values(array_filter([
            env('PHP_CLI_BINARY'),
            $this->siblingCliBinary(),
            PHP_BINDIR.DIRECTORY_SEPARATOR.'php',
            str_contains(PHP_BINARY, 'php-fpm') ? null : PHP_BINARY,
            'php',
        ]));

        if (DIRECTORY_SEPARATOR === '\\') {
            return $candidates[0] ?? 'php';
        }

        foreach ($candidates as $candidate) {
            if ($candidate === 'php' || is_executable($candidate)) {
                return $candidate;
            }
        }

        return 'php';
    }

    private function siblingCliBinary(): ?string
    {
        $candidate = dirname(PHP_BINDIR).DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'php';

        return $candidate !== PHP_BINARY ? $candidate : null;
    }
}
