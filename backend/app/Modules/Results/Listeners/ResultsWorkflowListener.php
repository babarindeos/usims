<?php

namespace App\Modules\Results\Listeners;

use App\Modules\Results\Models\ResultAmendment;
use App\Modules\Results\Models\ResultSheet;
use App\Modules\Results\Services\ResultService;
use App\Modules\Workflow\Events\WorkflowStageChanged;

class ResultsWorkflowListener
{
    public function handle(WorkflowStageChanged $event): void
    {
        match ($event->instance->subject_type) {
            (new ResultSheet)->getMorphClass() => app(ResultService::class)->syncFromWorkflow($event->instance),
            (new ResultAmendment)->getMorphClass() => app(ResultService::class)->syncAmendmentFromWorkflow($event->instance),
            default => null,
        };
    }
}
