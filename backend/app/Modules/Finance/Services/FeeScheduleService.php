<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\FeeItem;
use App\Modules\Finance\Models\FeeSchedule;
use App\Modules\Finance\Models\FeeScheduleLine;
use App\Modules\Identity\Models\User;
use App\Modules\Workflow\Models\WorkflowInstance;
use App\Modules\Workflow\Services\WorkflowEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Bursary drafts fee schedules; a second officer approves them through the workflow engine (maker-checker). */
class FeeScheduleService
{
    public const PROCESS = 'fee_schedule_approval';

    public function __construct(private WorkflowEngine $workflows) {}

    public function create(array $data, User $by): FeeSchedule
    {
        return FeeSchedule::create($data + ['status' => 'draft', 'version' => 1, 'created_by' => $by->id]);
    }

    public function update(FeeSchedule $schedule, array $data): FeeSchedule
    {
        $this->ensureEditable($schedule);
        $this->checkInstallments($data['installments'] ?? null);
        $schedule->update($data);

        return $schedule;
    }

    public function addLine(FeeSchedule $schedule, array $data): FeeScheduleLine
    {
        $this->ensureEditable($schedule);

        return $schedule->lines()->create($data + ['sort_order' => (int) $schedule->lines()->max('sort_order') + 1]);
    }

    public function updateLine(FeeScheduleLine $line, array $data): FeeScheduleLine
    {
        $this->ensureEditable($line->schedule);
        $line->update($data);

        return $line;
    }

    public function removeLine(FeeScheduleLine $line): void
    {
        $this->ensureEditable($line->schedule);
        $line->delete();
    }

    /** A new draft version copied from this one; the approved version stays in force until the new one is approved. */
    public function newVersion(FeeSchedule $schedule, User $by): FeeSchedule
    {
        if (FeeSchedule::where('based_on_id', $schedule->id)->whereIn('status', ['draft', 'in_review', 'returned'])->exists()) {
            throw ValidationException::withMessages(['schedule' => 'A newer draft of this schedule already exists.']);
        }

        return DB::transaction(function () use ($schedule, $by) {
            $copy = FeeSchedule::create($schedule->only(['academic_session_id', 'name', 'due_on', 'late_fee_amount', 'late_fee_after', 'installments', 'notes']) + [
                'version' => (int) FeeSchedule::where('academic_session_id', $schedule->academic_session_id)->where('name', $schedule->name)->max('version') + 1,
                'based_on_id' => $schedule->id, 'status' => 'draft', 'created_by' => $by->id,
            ]);
            foreach ($schedule->lines as $line) {
                $copy->lines()->create($line->only(['fee_item_id', 'amount', 'mandatory', 'conditions', 'sort_order']));
            }

            return $copy;
        });
    }

    public function submit(FeeSchedule $schedule, User $by, ?string $remarks): WorkflowInstance
    {
        $this->ensureEditable($schedule);
        if (! $schedule->lines()->exists()) {
            throw ValidationException::withMessages(['schedule' => 'Add at least one fee before submitting.']);
        }
        $inactive = FeeItem::whereIn('id', $schedule->lines()->select('fee_item_id'))->where('active', false)->pluck('name');
        if ($inactive->isNotEmpty()) {
            throw ValidationException::withMessages(['schedule' => 'These fee items are inactive: '.$inactive->join(', ')]);
        }
        $returned = WorkflowInstance::where('subject_type', $schedule->getMorphClass())->where('subject_id', $schedule->id)->where('status', WorkflowInstance::RETURNED)->first();

        return $returned
            ? $this->workflows->act($returned, $by, 'resubmit', $remarks)
            : $this->workflows->start(self::PROCESS, $schedule, $by, [], $remarks);
    }

    /** Keeps the schedule in step with its approval; an approved new version replaces the one it was copied from. */
    public function syncFromWorkflow(WorkflowInstance $instance): void
    {
        $schedule = FeeSchedule::find($instance->subject_id);
        if (! $schedule) {
            return;
        }
        $status = match ($instance->status) {
            WorkflowInstance::IN_PROGRESS => 'in_review',
            WorkflowInstance::RETURNED => 'returned',
            WorkflowInstance::APPROVED => 'approved',
            WorkflowInstance::REJECTED => 'rejected',
            WorkflowInstance::CANCELLED => 'draft',
            default => $schedule->status,
        };
        if ($status === $schedule->status) {
            return;
        }
        DB::transaction(function () use ($schedule, $status) {
            $schedule->forceFill(['status' => $status, 'approved_at' => $status === 'approved' ? now() : $schedule->approved_at])->save();
            if ($status === 'approved' && $schedule->basedOn?->status === 'approved') {
                $schedule->basedOn->forceFill(['status' => 'retired', 'retired_at' => now(), 'retire_reason' => "Replaced by version {$schedule->version}"])->save();
            }
        });
    }

    public function retire(FeeSchedule $schedule, string $reason): FeeSchedule
    {
        if ($schedule->status !== 'approved') {
            throw ValidationException::withMessages(['schedule' => 'Only an approved schedule can be retired.']);
        }
        $schedule->update(['status' => 'retired', 'retired_at' => now(), 'retire_reason' => $reason]);

        return $schedule;
    }

    public function checkInstallments(?array $plan): void
    {
        if (! $plan) {
            return;
        }
        $total = array_sum(array_map(fn ($s) => (float) $s['percent'], $plan));
        if (abs($total - 100) > 0.01) {
            throw ValidationException::withMessages(['installments' => 'Instalment percentages must add up to 100.']);
        }
    }

    private function ensureEditable(FeeSchedule $schedule): void
    {
        if (! $schedule->isEditable()) {
            throw ValidationException::withMessages(['schedule' => "This schedule is {$schedule->status}. Create a new version to change it."]);
        }
    }
}
