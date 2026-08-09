<?php

namespace App\Console\Commands;

use App\Models\TopicRadarRule;
use App\Models\User;
use App\Services\TopicRadarService;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ScanTopicRadar extends Command
{
    protected $signature = 'topic-radar:scan {--user=} {--rule=}';

    protected $description = 'Queue topic radar scans for enabled rules';

    public function handle(TopicRadarService $service): int
    {
        $rules = TopicRadarRule::query()
            ->where('enabled', true)
            ->when($this->option('user'), fn ($query, $userId) => $query->where('user_id', $userId))
            ->when($this->option('rule'), fn ($query, $ruleId) => $query->whereKey($ruleId))
            ->get();

        foreach ($rules as $rule) {
            $user = User::query()->find($rule->user_id);
            if ($user === null) {
                continue;
            }

            try {
                $run = $service->dispatchScan($user, collect([$rule]), 'scheduled');
                $this->line("Rule {$rule->id}: run {$run->id} queued.");
            } catch (ConflictHttpException) {
                $this->line("Rule {$rule->id}: scan already in progress.");
            }
        }

        return self::SUCCESS;
    }
}
