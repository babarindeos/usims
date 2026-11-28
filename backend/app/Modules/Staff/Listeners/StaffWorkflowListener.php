<?php

namespace App\Modules\Staff\Listeners;

use App\Modules\Staff\Models\StaffEvent;
use App\Modules\Staff\Services\HrService;
use App\Modules\Workflow\Events\WorkflowStageChanged;

class StaffWorkflowListener
{
    public function handle(WorkflowStageChanged $event): void
    {
        if ($event->instance->subject_type === (new StaffEvent)->getMorphClass()) {
            app(HrService::class)->syncFromWorkflow($event->instance);
        }
    }
}
