<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

class BackgroundArtisan
{
    public function run(string $command, array $arguments = []): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $process = new Process([
                'powershell.exe',
                '-NoProfile',
                '-NonInteractive',
                '-Command',
                $this->windowsScript($command, $arguments),
            ]);
            $process->setTimeout(10)->run();

            if (!$process->isSuccessful()) {
                throw new RuntimeException('后台任务暂时无法启动，请稍后重试。');
            }

            return;
        }

        $parts = array_map('escapeshellarg', array_merge([
            $this->phpCliBinary(),
            base_path('artisan'),
            $command,
        ], $arguments));

        $log = storage_path('logs/background-artisan.log');
        $shell = 'nohup '.implode(' ', $parts).' >> '.escapeshellarg($log).' 2>&1 &';
        $process = Process::fromShellCommandline($shell);
        $process->setTimeout(10)->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException('后台任务暂时无法启动，请稍后重试。');
        }
    }

    private function windowsScript(string $command, array $arguments = []): string
    {
        $quote = fn (string $value): string => "'".str_replace("'", "''", $value)."'";
        $artisanArguments = array_map($quote, array_merge([
            base_path('artisan'),
            $command,
        ], $arguments));

        return 'Start-Process -FilePath '.$quote($this->phpCliBinary())
            .' -ArgumentList @('.implode(', ', $artisanArguments).')'
            .' -WorkingDirectory '.$quote(base_path())
            .' -WindowStyle Hidden';
    }

    private function phpCliBinary(): string
    {
        $candidates = array_values(array_filter([
            env('PHP_CLI_BINARY'),
            str_contains(PHP_BINARY, 'php-fpm') ? null : PHP_BINARY,
            PHP_BINDIR.DIRECTORY_SEPARATOR.'php',
            $this->siblingCliBinary(),
            'php',
        ]));

        if (DIRECTORY_SEPARATOR === '\\') {
            foreach ($candidates as $candidate) {
                if ($candidate === 'php' || is_file($candidate)) {
                    return $candidate;
                }
            }

            return 'php';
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
