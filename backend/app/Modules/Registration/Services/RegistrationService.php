<?php

namespace App\Modules\Registration\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\Semester;
use App\Modules\Registration\Events\CourseRegistrationApproved;
use App\Modules\Registration\Events\RegistrationChanged;
use App\Modules\Registration\Models\CourseRegistration;
use App\Modules\Registration\Models\CourseRegistrationItem;
use App\Modules\Registration\Models\RegistrationChange;
use App\Modules\Registry\Models\Student;
use App\Modules\Workflow\Exceptions\WorkflowException;
use App\Modules\Workflow\Models\WorkflowInstance;
use App\Modules\Workflow\Services\WorkflowEngine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Course registration (PRD Part 11): students choose from their catalogue, submit, and the
 * configured approval chain (process course_registration, matched on programme, level and
 * department) decides. A chain with no stages approves at once. Approved registrations change
 * only through add/drop (process registration_change), and nothing is deleted.
 */
class RegistrationService
{
    public const PROCESS = 'course_registration';

    public const CHANGE_PROCESS = 'registration_change';

    public function __construct(private RegistrationRules $rules, private WorkflowEngine $workflows) {}

    public function open(Student $student, Semester $semester): CourseRegistration
    {
        return CourseRegistration::firstOrCreate(
            ['student_id' => $student->id, 'semester_id' => $semester->id],
            ['academic_session_id' => $semester->academic_session_id, 'level' => $student->current_level, 'curriculum_version_id' => $student->curriculum_version_id, 'status' => 'draft'],
        );
    }

    /** Replaces the selection on a draft or returned registration. */
    public function select(CourseRegistration $registration, array $offeringIds): CourseRegistration
    {
        if (! $registration->isEditable()) {
            throw ValidationException::withMessages(['registration' => "This registration is {$registration->status}; use add/drop to change it."]);
        }
        $rows = $this->pick($registration, $offeringIds);

        DB::transaction(function () use ($registration, $rows) {
            $registration->items()->where('status', 'selected')->delete();
            foreach ($rows as $row) {
                $registration->items()->create([
                    'course_offering_id' => $row['offering']['pk'], 'course_id' => $row['course_id'], 'credit_units' => $row['units'],
                    'category' => $row['category'], 'status' => 'selected',
                ]);
            }
        });

        return $registration->refresh();
    }

    public function submit(CourseRegistration $registration, User $by): CourseRegistration
    {
        if (! $registration->isEditable()) {
            throw ValidationException::withMessages(['registration' => "This registration is already {$registration->status}."]);
        }
        $student = $registration->student;
        $checks = $this->rules->eligibility($student, $registration->semester);
        if (! $this->rules->eligible($checks)) {
            throw ValidationException::withMessages(['eligibility' => collect($checks)->reject(fn ($c) => $c['passed'])->map(fn ($c) => "{$c['check']}: {$c['detail']}")->values()->all()]);
        }
        $items = $registration->liveItems()->get();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['courses' => 'Choose at least one course.']);
        }
        // Re-check every choice against today's catalogue (a class may have filled, an offering been cancelled).
        $this->pick($registration, $items->map(fn ($i) => $i->offering->uuid)->all());
        $limits = $this->rules->limits($student);
        $this->checkLoad($registration, $this->catalogueFor($registration), $items->pluck('course_id')->all(), $limits);

        DB::transaction(function () use ($registration, $limits, $by) {
            $registration->update(['status' => 'in_review', 'submitted_at' => now(), 'min_units' => $limits['min'], 'max_units' => $limits['max']]);
            $this->history($registration, 'submitted', ['units' => $registration->units()], $by);
        });
        $returned = WorkflowInstance::where('subject_type', $registration->getMorphClass())->where('subject_id', $registration->id)->where('status', WorkflowInstance::RETURNED)->first();
        try {
            $returned
                ? $this->workflows->act($returned, $by, 'resubmit')
                : $this->workflows->start(self::PROCESS, $registration, $by, $this->context($student));
        } catch (WorkflowException $e) {
            $registration->update(['status' => $returned ? 'returned' : 'draft', 'submitted_at' => null]);
            throw ValidationException::withMessages(['registration' => $e->getMessage()]);
        }

        return $registration->refresh();
    }

    /** An authorised exception to the credit limits for one registration. */
    public function grantException(CourseRegistration $registration, string $reason, User $by): CourseRegistration
    {
        $registration->update(['exception_reason' => $reason, 'exception_by' => $by->id]);
        $this->history($registration, 'exception', ['reason' => $reason], $by);

        return $registration;
    }

    public function syncFromWorkflow(WorkflowInstance $instance): void
    {
        $registration = CourseRegistration::find($instance->subject_id);
        if (! $registration || $registration->status === 'approved') {
            return;
        }
        match ($instance->status) {
            WorkflowInstance::APPROVED => $this->finalise($registration),
            WorkflowInstance::RETURNED => $this->mark($registration, 'returned'),
            WorkflowInstance::REJECTED => $this->mark($registration, 'rejected'),
            WorkflowInstance::CANCELLED => $this->mark($registration, 'draft'),
            default => null,
        };
    }

    /** Asks for courses to be added or dropped on an approved registration during add/drop. */
    public function requestChange(CourseRegistration $registration, array $addOfferingIds, array $dropItemIds, string $reason, User $by): RegistrationChange
    {
        if ($registration->status !== 'approved') {
            throw ValidationException::withMessages(['registration' => 'Only an approved registration can be changed.']);
        }
        if (! $addOfferingIds && ! $dropItemIds) {
            throw ValidationException::withMessages(['courses' => 'Choose a course to add or drop.']);
        }
        if ($registration->changes()->whereIn('status', ['in_review', 'returned'])->exists()) {
            throw ValidationException::withMessages(['registration' => 'An add/drop request is already waiting for approval.']);
        }
        $student = $registration->student;
        $window = collect($this->rules->eligibility($student, $registration->semester, 'add_drop'))
            ->whereIn('check', ['Student status', 'Add/drop period', 'Semester'])->reject(fn ($c) => $c['passed']);
        if ($window->isNotEmpty()) {
            throw ValidationException::withMessages(['eligibility' => $window->map(fn ($c) => "{$c['check']}: {$c['detail']}")->values()->all()]);
        }
        $live = $registration->liveItems()->get();
        $drops = $live->whereIn('id', $dropItemIds);
        if ($drops->count() !== count(array_unique($dropItemIds))) {
            throw ValidationException::withMessages(['drop' => 'Only courses on this registration can be dropped.']);
        }
        $adds = $addOfferingIds ? $this->pick($registration, $addOfferingIds, $live->pluck('course_id')->diff($drops->pluck('course_id'))->all()) : collect();
        $after = $live->pluck('course_id')->diff($drops->pluck('course_id'))->merge($adds->pluck('course_id'))->values()->all();
        $this->checkLoad($registration, $this->catalogueFor($registration), $after, ['min' => $registration->min_units, 'max' => $registration->max_units]);

        $change = DB::transaction(function () use ($registration, $adds, $drops, $reason, $by) {
            $change = $registration->changes()->create([
                'add_offering_ids' => $adds->map(fn ($r) => $r['offering']['pk'])->values()->all(), 'drop_item_ids' => $drops->pluck('id')->values()->all(),
                'reason' => $reason, 'status' => 'in_review', 'requested_by' => $by->id,
            ]);
            $this->history($registration, 'change_requested', ['add' => $adds->pluck('code')->all(), 'drop' => $drops->map(fn ($d) => $d->course->code)->values()->all(), 'reason' => $reason], $by);

            return $change;
        });
        $this->workflows->start(self::CHANGE_PROCESS, $change, $by, $this->context($student));

        return $change->refresh();
    }

    public function syncChangeFromWorkflow(WorkflowInstance $instance): void
    {
        $change = RegistrationChange::find($instance->subject_id);
        if (! $change || in_array($change->status, ['applied', 'rejected', 'cancelled'], true)) {
            return;
        }
        match ($instance->status) {
            WorkflowInstance::APPROVED => $this->apply($change),
            WorkflowInstance::RETURNED => $change->update(['status' => 'returned']),
            WorkflowInstance::REJECTED => $change->update(['status' => 'rejected']) && $this->history($change->registration, 'change_rejected', ['change' => $change->uuid], null),
            WorkflowInstance::CANCELLED => $change->update(['status' => 'cancelled']),
            default => $change->update(['status' => 'in_review']),
        };
    }

    /** Catalogue rows for the chosen offerings; every one must be available and not a duplicate course. */
    private function pick(CourseRegistration $registration, array $offeringIds, array $alreadyOn = []): Collection
    {
        $catalogue = $this->catalogueFor($registration)->filter(fn ($r) => $r['offering'])->keyBy(fn ($r) => $r['offering']['id']);
        $rows = collect(array_unique($offeringIds))->map(function ($id) use ($catalogue) {
            $row = $catalogue[$id] ?? throw ValidationException::withMessages(['courses' => 'One of the chosen courses is not open to you this semester.']);
            if (! $row['available']) {
                throw ValidationException::withMessages(['courses' => "{$row['code']}: {$row['reason']}"]);
            }

            return $row;
        });
        $courseIds = $rows->pluck('course_id');
        if ($courseIds->duplicates()->isNotEmpty() || $courseIds->intersect($alreadyOn)->isNotEmpty()) {
            throw ValidationException::withMessages(['courses' => 'A course can be registered only once in a semester.']);
        }

        return $rows->values();
    }

    private function catalogueFor(CourseRegistration $registration): Collection
    {
        return $this->rules->catalogue($registration->student, $registration->semester);
    }

    /** Credit load, elective groups and co-requisites for a proposed set of course ids. */
    private function checkLoad(CourseRegistration $registration, Collection $catalogue, array $courseIds, array $limits): void
    {
        $chosen = $catalogue->whereIn('course_id', $courseIds);
        $units = (int) $chosen->sum('units');
        $errors = [];
        if (! $registration->exception_reason) {
            if ($limits['min'] !== null && $units < $limits['min']) {
                $errors[] = "Your load is {$units} units; the minimum is {$limits['min']}.";
            }
            if ($limits['max'] !== null && $units > $limits['max']) {
                $errors[] = "Your load is {$units} units; the maximum is {$limits['max']}.";
            }
        }
        foreach ($catalogue->whereNotNull('elective_group')->groupBy(fn ($r) => $r['elective_group']['code']) as $group) {
            $g = $group->first()['elective_group'];
            $picked = (int) $group->whereIn('course_id', $courseIds)->sum('units');
            if ($g['max_units'] !== null && $picked > $g['max_units']) {
                $errors[] = "{$g['name']}: at most {$g['max_units']} units ({$picked} chosen).";
            }
            if ($g['min_units'] > 0 && $picked < $g['min_units'] && $group->contains(fn ($r) => $r['available'])) {
                $errors[] = "{$g['name']}: at least {$g['min_units']} units ({$picked} chosen).";
            }
        }
        foreach ($chosen as $row) {
            foreach ($row['corequisites'] as $co) {
                if (! in_array($co['course_id'], $courseIds, true) && ! $this->rules->taken($registration->student)->contains($co['course_id'])) {
                    $errors[] = "{$row['code']} must be taken with {$co['code']}.";
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages(['courses' => $errors]);
        }
    }

    private function finalise(CourseRegistration $registration): void
    {
        DB::transaction(function () use ($registration) {
            $registration = CourseRegistration::whereKey($registration->id)->lockForUpdate()->first();
            if ($registration->status === 'approved') {
                return;
            }
            $registration->items()->where('status', 'selected')->update(['status' => 'registered', 'registered_at' => now()]);
            $registration->update(['status' => 'approved', 'approved_at' => now()]);
            $this->history($registration, 'approved', ['units' => $registration->units()], null);
        });
        DB::afterCommit(fn () => CourseRegistrationApproved::dispatch($registration->fresh()));
    }

    private function apply(RegistrationChange $change): void
    {
        $added = [];
        $dropped = [];
        DB::transaction(function () use ($change, &$added, &$dropped) {
            $change = RegistrationChange::whereKey($change->id)->lockForUpdate()->first();
            if ($change->status === 'applied') {
                return;
            }
            $registration = $change->registration;
            $drops = $registration->items()->whereIn('id', $change->drop_item_ids)->where('status', 'registered')->get();
            foreach ($drops as $item) {
                $item->update(['status' => 'dropped', 'dropped_at' => now(), 'dropped_by_change_id' => $change->id]);
                $dropped[] = $item->id;
            }
            $catalogue = $this->catalogueFor($registration)->filter(fn ($r) => $r['offering'])->keyBy(fn ($r) => $r['offering']['pk']);
            foreach ($change->add_offering_ids as $offeringId) {
                $row = $catalogue[$offeringId] ?? null;
                if (! $row) {
                    continue; // offering withdrawn since the request; recorded in history below
                }
                $added[] = $registration->items()->create([
                    'course_offering_id' => $offeringId, 'course_id' => $row['course_id'], 'credit_units' => $row['units'], 'category' => $row['category'],
                    'status' => 'registered', 'registered_at' => now(), 'added_by_change_id' => $change->id,
                ])->id;
            }
            $change->update(['status' => 'applied', 'applied_at' => now()]);
            $this->history($registration, 'change_applied', ['change' => $change->uuid, 'added' => count($added), 'dropped' => count($dropped), 'units' => $registration->units()], null);
        });
        $registration = $change->registration->fresh();
        DB::afterCommit(fn () => RegistrationChanged::dispatch($registration, $added, $dropped));
    }

    private function mark(CourseRegistration $registration, string $status): void
    {
        $registration->update(['status' => $status]);
        $this->history($registration, $status, null, null);
    }

    private function context(Student $student): array
    {
        $student->loadMissing('programme.orgUnit');

        return ['programme' => $student->programme->code, 'level' => (int) $student->current_level, 'department' => $student->programme->orgUnit?->code];
    }

    public function history(CourseRegistration $registration, string $action, ?array $detail, ?User $by): bool
    {
        $registration->history()->create(['action' => $action, 'detail' => $detail, 'user_id' => $by?->id]);

        return true;
    }

    /** Items currently registered, for other modules and the form. */
    public function registered(CourseRegistration $registration): Collection
    {
        return CourseRegistrationItem::with(['course', 'offering'])->where('course_registration_id', $registration->id)->where('status', 'registered')->get();
    }

    /** Registered items on an offering in approved registrations, for result sheets and exams. */
    public function registeredOn(int $offeringId): Collection
    {
        return CourseRegistrationItem::with(['registration.student.person'])->where('course_offering_id', $offeringId)->where('status', 'registered')
            ->whereHas('registration', fn ($q) => $q->where('status', 'approved'))->get();
    }

    /** Every offering the student is registered on in an approved registration, with its course code, for graduation checks. */
    public function registeredOfferingsFor(int $studentId): Collection
    {
        return CourseRegistrationItem::with('course')->where('status', 'registered')
            ->whereHas('registration', fn ($q) => $q->where('student_id', $studentId)->where('status', 'approved'))->get()
            ->map(fn ($i) => ['offering_id' => $i->course_offering_id, 'code' => $i->course->code]);
    }
}
