<?php

namespace App\Modules\Graduation\Listeners;

use App\Modules\Graduation\Models\GraduationList;
use App\Modules\Graduation\Services\GraduationService;
use App\Modules\Workflow\Events\WorkflowStageChanged;

class GraduationWorkflowListener
{
    public function handle(WorkflowStageChanged $event): void
    {
        if ($event->instance->subject_type === (new GraduationList)->getMorphClass()) {
            app(GraduationService::class)->syncFromWorkflow($event->instance);
        }
    }
}
