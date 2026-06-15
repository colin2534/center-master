<?php

namespace App\Console\Commands;

use App\Services\Payment\ShouqianbaService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ShouqianbaActivate extends Command
{
    protected $signature = 'shouqianba:activate {--write-env : Write terminal credentials to .env}';

    protected $description = 'Activate Shouqianba terminal and store terminal credentials';

    public function handle(ShouqianbaService $service): int
    {
        $result = $service->activate();

        if ($this->option('write-env')) {
            $service->persistActivation($result);
            $this->components->info('Shouqianba terminal activated and saved to .env.');
        } else {
            $this->components->info('Shouqianba terminal activated. Re-run with --write-env to persist credentials.');
        }

        $this->line('terminal_sn: '.$this->mask($result['terminal_sn']));
        $this->line('terminal_key: '.$this->mask($result['terminal_key']));

        return self::SUCCESS;
    }

    private function mask(string $value): string
    {
        if (strlen($value) <= 8) {
            return str_repeat('*', strlen($value));
        }

        return Str::substr($value, 0, 4).'****'.Str::substr($value, -4);
    }
}
