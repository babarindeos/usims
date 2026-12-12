<?php

namespace App\Modules\Staff\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffEvent;
use App\Modules\Workflow\Exceptions\WorkflowException;
use App\Modules\Workflow\Models\WorkflowInstance;
use App\Modules\Workflow\Services\WorkflowEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The employment lifecycle (PRD 15.5). HR records an event with its effective date and reason; the
 * `staff_event` approval chain decides it; on approval the staff record changes through StaffService,
 * so other modules hear about status changes (course assignments are flagged, access is withdrawn
 * on exit). The fields as they were are kept on the event.
 */
class HrService
{
    public const PROCESS = 'staff_event';

    public const LEAVE_TYPES = ['annual', 'sick', 'maternity', 'paternity', 'study', 'sabbatical', 'casual', 'other'];

    public function __construct(private StaffService $staff, private WorkflowEngine $workflows) {}

    public function record(Staff $staff, string $type, string $effectiveOn, array $details, string $reason, User $by): StaffEvent
    {
        if (! array_key_exists($type, StaffEvent::TYPES)) {
            throw ValidationException::withMessages(['type' => 'Unknown employment event.']);
        }
        $details = $this->details($type, $details);
        $this->checkStatus($staff, $type);
        if ($staff->events()->whereIn('status', ['in_review', 'returned'])->exists()) {
            throw ValidationException::withMessages(['type' => 'Another event for this staff member is waiting for a decision.']);
        }

        return DB::transaction(function () use ($staff, $type, $effectiveOn, $details, $reason, $by) {
            $event = $staff->events()->create(['type' => $type, 'effective_on' => $effectiveOn, 'details' => $details ?: null, 'reason' => $reason, 'status' => 'in_review', 'recorded_by' => $by->id]);
            try {
                $this->workflows->start(self::PROCESS, $event, $by, ['type' => $type, 'category' => $staff->category, 'department' => $staff->orgUnit?->code]);
            } catch (WorkflowException $e) {
                throw ValidationException::withMessages(['type' => $e->getMessage()]);
            }

            return $event->refresh();
        });
    }

    public function syncFromWorkflow(WorkflowInstance $instance): void
    {
        $event = StaffEvent::find($instance->subject_id);
        if (! $event || ! in_array($event->status, ['in_review', 'returned'], true)) {
            return;
        }
        match ($instance->status) {
            WorkflowInstance::APPROVED => $this->apply($event),
            WorkflowInstance::RETURNED => $event->update(['status' => 'returned']),
            WorkflowInstance::REJECTED, WorkflowInstance::CANCELLED => $event->update(['status' => 'rejected']),
            default => null,
        };
    }

    private function apply(StaffEvent $event): void
    {
        DB::transaction(function () use ($event) {
            $event = StaffEvent::whereKey($event->id)->lockForUpdate()->first();
            $staff = Staff::whereKey($event->staff_id)->lockForUpdate()->first();
            $this->checkStatus($staff, $event->type);
            $d = $event->details ?? [];
            $changes = match ($event->type) {
                'promotion' => array_filter(['rank' => $d['rank'] ?? null, 'grade_level' => $d['grade_level'] ?? null, 'step' => $d['step'] ?? null], fn ($v) => $v !== null),
                'transfer', 'deployment' => array_filter(['org_unit_id' => $d['org_unit_id'] ?? null, 'position' => $d['position'] ?? null], fn ($v) => $v !== null),
                'confirmation' => ['confirmed_on' => $event->effective_on->toDateString()],
                default => [],
            };
            if ($to = StaffEvent::TYPES[$event->type]) {
                $changes['employment_status'] = $to;
            }
            if ($to === 'exited') {
                $changes += ['exited_on' => $event->effective_on->toDateString(), 'exit_reason' => $event->type];
            }
            $before = collect($staff->only(array_keys($changes)))->map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v)->all();
            $event->update(['status' => 'applied', 'applied_at' => now(), 'before' => $before ?: null]);
            if ($changes) {
                $this->staff->update($staff, $changes, ucfirst(str_replace('_', ' ', $event->type)).": {$event->reason}");
            }
        });
    }

    private function details(string $type, array $details): array
    {
        $rules = match ($type) {
            'promotion' => ['rank' => ['required', 'string', 'max:100'], 'grade_level' => ['nullable', 'string', 'max:20'], 'step' => ['nullable', 'integer', 'min:1', 'max:30']],
            'transfer', 'deployment' => ['org_unit_id' => ['required', 'string', 'exists:org_units,uuid'], 'position' => ['nullable', 'string', 'max:120']],
            'leave' => ['leave_type' => ['required', Rule::in(self::LEAVE_TYPES)], 'ends_on' => ['nullable', 'date']],
            'secondment' => ['organisation' => ['required', 'string', 'max:255'], 'ends_on' => ['nullable', 'date']],
            'training' => ['title' => ['required', 'string', 'max:255'], 'provider' => ['nullable', 'string', 'max:255'], 'ends_on' => ['nullable', 'date']],
            'discipline' => ['action' => ['required', 'string', 'max:255']],
            default => [],
        };
        $clean = Validator::make($details, $rules)->validate();
        if (isset($clean['org_unit_id'])) {
            $unit = OrgUnit::where('uuid', $clean['org_unit_id'])->first();
            $clean['org_unit_id'] = $unit->id;
            $clean['org_unit'] = $unit->name;
        }

        return array_filter($clean, fn ($v) => $v !== null);
    }

    private function checkStatus(Staff $staff, string $type): void
    {
        $status = $staff->employment_status;
        $problem = match (true) {
            $status === 'exited' => 'This staff member has exited; no further events can be recorded.',
            $type === 'suspension' && $status !== 'active' => "Only an active staff member can be suspended (status is {$status}).",
            $type === 'reinstatement' && $status !== 'suspended' => 'Only a suspended staff member can be reinstated.',
            $type === 'resumption' && $status !== 'on_leave' => 'Only a staff member on leave or secondment can resume.',
            in_array($type, ['leave', 'secondment'], true) && $status !== 'active' => "Only an active staff member can go on {$type}.",
            $type === 'confirmation' && $staff->confirmed_on !== null => 'This appointment is already confirmed.',
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['type' => $problem]);
        }
    }
}
