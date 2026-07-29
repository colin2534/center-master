<?php

namespace App\Console\Commands;

use App\Services\ContentSources\ContentTrendDashboardService;
use Illuminate\Console\Command;
use Throwable;

class SyncContentTrends extends Command
{
    protected $signature = 'content-trends:sync {--platforms= : Comma-separated source keys or platform names}';

    protected $description = 'Collect configured platform hot lists and persist trend snapshots';

    public function handle(ContentTrendDashboardService $service): int
    {
        $platforms = collect(explode(',', (string) $this->option('platforms')))
            ->map(fn (string $platform) => trim($platform))
            ->filter()
            ->values()
            ->all();

        try {
            $result = $service->dashboard(true, $platforms);
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Hot list synchronization failed.');

            return self::FAILURE;
        }

        $cardCount = collect($result['groups'] ?? [])->sum(
            fn (array $group) => count($group['cards'] ?? [])
        );
        $this->info("Synchronized {$cardCount} hot-list cards.");

        return self::SUCCESS;
    }
}
