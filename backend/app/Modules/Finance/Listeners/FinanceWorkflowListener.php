<?php

namespace App\Modules\Finance\Listeners;

use App\Modules\Finance\Models\FeeAdjustment;
use App\Modules\Finance\Models\FeeSchedule;
use App\Modules\Finance\Models\Refund;
use App\Modules\Finance\Services\AdjustmentService;
use App\Modules\Finance\Services\FeeScheduleService;
use App\Modules\Finance\Services\RefundService;
use App\Modules\Workflow\Events\WorkflowStageChanged;

class FinanceWorkflowListener
{
    public function handle(WorkflowStageChanged $event): void
    {
        match ($event->instance->subject_type) {
            (new FeeSchedule)->getMorphClass() => app(FeeScheduleService::class)->syncFromWorkflow($event->instance),
            (new FeeAdjustment)->getMorphClass() => app(AdjustmentService::class)->syncFromWorkflow($event->instance),
            (new Refund)->getMorphClass() => app(RefundService::class)->syncFromWorkflow($event->instance),
            default => null,
        };
    }
}
