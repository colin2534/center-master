<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\AiGateway\InitializeUnifiedAiIntegrations;

class InitializeUnifiedAi extends Command
{
    protected $signature = 'ai:initialize-categories {--from-stdin : Read provider keys from JSON stdin}';
    protected $description = 'Explicit local-only initialization of unified AI defaults; never generates media';

    public function handle(InitializeUnifiedAiIntegrations $initializer): int
    {
        if (!app()->environment('local')) { $this->error('此初始化仅允许本地环境运行。'); return self::FAILURE; }
        try {
            $secrets = $this->option('from-stdin') ? json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR) : [];
            $result = $initializer->run($secrets);
            $this->info(json_encode($result, JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('初始化失败并回滚：'.$e->getMessage());
            return self::FAILURE;
        }
    }
}
