<?php

namespace App\Console\Commands;

use App\Models\TopicRadarRule;
use App\Services\TopicRadarService;
use Illuminate\Console\Command;

class ScanTopicRadar extends Command
{
    protected $signature = 'topic-radar:scan {--user=} {--rule=}';
    protected $description = 'Scan collected materials and trends for topic radar candidates';

    public function handle(TopicRadarService $service): int
    {
        $rules = TopicRadarRule::query()
            ->where('enabled', true)
            ->when($this->option('user'), fn ($query, $userId) => $query->where('user_id', $userId))
            ->when($this->option('rule'), fn ($query, $ruleId) => $query->whereKey($ruleId))
            ->get();

        foreach ($rules as $rule) {
            $result = $service->scan($rule, 'scheduled');
            $this->line("Rule {$rule->id}: {$result['selected']} candidates selected.");
            if ($result['selected'] === 0) {
                $this->line('Diagnostics: '.json_encode($result['diagnostics'] ?? [], JSON_UNESCAPED_UNICODE));
            }
        }

        return self::SUCCESS;
    }
}
