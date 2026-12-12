<?php

namespace App\Modules\Registration\Listeners;

use App\Modules\Registration\Models\CourseRegistration;
use App\Modules\Registration\Models\RegistrationChange;
use App\Modules\Registration\Services\RegistrationService;
use App\Modules\Workflow\Events\WorkflowStageChanged;

class RegistrationWorkflowListener
{
    public function handle(WorkflowStageChanged $event): void
    {
        match ($event->instance->subject_type) {
            (new CourseRegistration)->getMorphClass() => app(RegistrationService::class)->syncFromWorkflow($event->instance),
            (new RegistrationChange)->getMorphClass() => app(RegistrationService::class)->syncChangeFromWorkflow($event->instance),
            default => null,
        };
    }
}
