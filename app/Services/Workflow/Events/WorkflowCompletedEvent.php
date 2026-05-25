<?php

namespace App\Services\Workflow\Events;

use App\Models\UserWorkflow;
use Illuminate\Foundation\Events\Dispatchable;

class WorkflowCompletedEvent
{
    use Dispatchable;

    public function __construct(
        public UserWorkflow $workflow,
        public array $cozeResult,
        public bool $isFailed = false
    ) {}
}
