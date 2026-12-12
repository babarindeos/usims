<?php

namespace App\Modules\Results\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\Setting;
use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Offerings\Models\CourseOfferingStaff;
use App\Modules\Registration\Models\CourseRegistrationItem;
use App\Modules\Registration\Services\RegistrationService;
use App\Modules\Registry\Models\Student;
use App\Modules\Results\Events\ResultAmended;
use App\Modules\Results\Events\ResultsPublished;
use App\Modules\Results\Models\ResultAmendment;
use App\Modules\Results\Models\ResultEntry;
use App\Modules\Results\Models\ResultSheet;
use App\Modules\Results\Models\StudentResult;
use App\Modules\Staff\Models\Staff;
use App\Modules\Workflow\Exceptions\WorkflowException;
use App\Modules\Workflow\Models\WorkflowInstance;
use App\Modules\Workflow\Services\WorkflowEngine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Score sheets per offering (PRD 13.2 to 13.4). Lecturers assigned to the offering enter scores;
 * submission starts the configured approval chain; approval writes the academic record; publication
 * releases it to students; corrections after approval are amendments that add a new version.
 */
class ResultService
{
    public const PROCESS = 'result_approval';

    public const AMENDMENT_PROCESS = 'result_amendment';

    /** Teaching roles that may enter scores unless the institution changes the setting. */
    public const DEFAULT_ENTRY_ROLES = ['lecturer', 'coordinator', 'examiner'];

    public function __construct(private ResultsConfig $config, private GradeCalculator $calculator, private WorkflowEngine $workflows, private RegistrationService $registrations) {}

    /** The sheet for an offering, created on first use, with an entry for every registered student while it is editable. */
    public function sheetFor(CourseOffering $offering): ResultSheet
    {
        $sheet = DB::transaction(function () use ($offering) {
            $sheet = ResultSheet::where('course_offering_id', $offering->id)->lockForUpdate()->first();
            if (! $sheet) {
                $programmeId = $offering->programmes()->value('programme_id');
                $policy = $this->config->policyFor($programmeId);
                $sheet = ResultSheet::create(['course_offering_id' => $offering->id, 'grading_scale_id' => $policy->grading_scale_id, 'assessment_scheme_id' => $policy->assessment_scheme_id, 'status' => 'draft']);
            }
            if ($sheet->isEditable()) {
                $items = $this->registrations->registeredOn($offering->id)->keyBy(fn ($i) => $i->registration->student_id);
                $existing = $sheet->entries()->get()->keyBy('student_id');
                foreach ($items as $studentId => $item) {
                    if (! $existing->has($studentId)) {
                        $sheet->entries()->create(['student_id' => $studentId, 'course_registration_item_id' => $item->id]);
                    }
                }
                $existing->reject(fn ($e, $studentId) => $items->has($studentId))->each->delete(); // dropped during add/drop
            }

            return $sheet;
        });

        return $sheet->load(['scale.bands', 'scheme.components']);
    }

    /** Whether the user teaches this offering in a role allowed to enter results. */
    public function teaches(User $user, CourseOffering $offering): bool
    {
        if (! $user->person_id) {
            return false;
        }
        $roles = Setting::where('key', 'result_entry_roles')->value('value') ?? self::DEFAULT_ENTRY_ROLES;

        return CourseOfferingStaff::where('course_offering_id', $offering->id)->where('status', 'active')->whereIn('role', $roles)
            ->whereIn('staff_id', Staff::where('person_id', $user->person_id)->where('employment_status', 'active')->select('id'))->exists();
    }

    /** @param list<array{student_id: string, scores?: ?array, remark?: ?string}> $rows */
    public function saveScores(ResultSheet $sheet, array $rows, User $by): ResultSheet
    {
        if (! $sheet->isEditable()) {
            throw ValidationException::withMessages(['sheet' => "This result sheet is {$sheet->status} and cannot be edited."]);
        }
        $students = Student::whereIn('uuid', collect($rows)->pluck('student_id'))->pluck('id', 'uuid');
        DB::transaction(function () use ($sheet, $rows, $students, $by) {
            foreach ($rows as $n => $row) {
                $entry = $sheet->entries()->where('student_id', $students[$row['student_id']] ?? 0)->first()
                    ?? throw ValidationException::withMessages(["rows.{$n}.student_id" => 'This student is not registered on the course.']);
                $graded = $this->calculator->grade($sheet->scheme, $sheet->scale, $row['scores'] ?? null, $row['remark'] ?? null, "rows.{$n}.scores");
                $entry->update($graded + ['entered_by' => $by->id]);
            }
        });

        return $sheet;
    }

    public function submit(ResultSheet $sheet, User $by): ResultSheet
    {
        if (! $sheet->isEditable()) {
            throw ValidationException::withMessages(['sheet' => "This result sheet is already {$sheet->status}."]);
        }
        $entries = $sheet->entries()->with('student')->get();
        if ($entries->isEmpty()) {
            throw ValidationException::withMessages(['sheet' => 'No students are registered on this course.']);
        }
        $missing = $entries->filter(fn (ResultEntry $e) => $e->grade === null);
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['sheet' => 'Scores are missing for '.$missing->count().' student(s): '.$missing->take(5)->map(fn ($e) => $e->student->matric_no)->join(', ').'. Enter every component, or mark the student absent or incomplete.']);
        }
        $returned = WorkflowInstance::where('subject_type', $sheet->getMorphClass())->where('subject_id', $sheet->id)->where('status', WorkflowInstance::RETURNED)->first();
        $sheet->update(['status' => 'in_review', 'submitted_by' => $by->id, 'submitted_at' => now()]);
        try {
            $returned ? $this->workflows->act($returned, $by, 'resubmit') : $this->workflows->start(self::PROCESS, $sheet, $by, $this->context($sheet->offering));
        } catch (WorkflowException $e) {
            $sheet->update(['status' => $returned ? 'returned' : 'draft', 'submitted_at' => null]);
            throw ValidationException::withMessages(['sheet' => $e->getMessage()]);
        }

        return $sheet->refresh();
    }

    public function syncFromWorkflow(WorkflowInstance $instance): void
    {
        $sheet = ResultSheet::find($instance->subject_id);
        if (! $sheet || in_array($sheet->status, ['approved', 'published'], true)) {
            return;
        }
        match ($instance->status) {
            WorkflowInstance::APPROVED => $this->approve($sheet),
            WorkflowInstance::RETURNED, WorkflowInstance::REJECTED => $sheet->update(['status' => 'returned']),
            WorkflowInstance::CANCELLED => $sheet->update(['status' => 'draft']),
            default => null,
        };
    }

    /** Approved scores become the academic record, not yet visible to students. */
    private function approve(ResultSheet $sheet): void
    {
        DB::transaction(function () use ($sheet) {
            $sheet = ResultSheet::whereKey($sheet->id)->lockForUpdate()->first();
            if ($sheet->status !== 'in_review') {
                return;
            }
            $offering = $sheet->offering()->with(['semester', 'course'])->first();
            foreach ($sheet->entries()->with('student')->get() as $entry) {
                $item = CourseRegistrationItem::with('registration')->find($entry->course_registration_item_id);
                StudentResult::create([
                    'student_id' => $entry->student_id, 'course_id' => $offering->course_id, 'course_offering_id' => $offering->id, 'result_sheet_id' => $sheet->id,
                    'academic_session_id' => $offering->semester->academic_session_id, 'semester_id' => $offering->semester_id,
                    'level' => $item?->registration?->level ?? $entry->student->current_level, 'credit_units' => $item?->credit_units ?? $offering->course->credit_units,
                    'scores' => $entry->scores, 'remark' => $entry->remark, 'total' => $entry->total, 'grade' => $entry->grade, 'point' => $entry->point, 'passed' => $entry->passed,
                    'version' => 1,
                ]);
            }
            $sheet->update(['status' => 'approved', 'approved_at' => now()]);
        });
    }

    /** Releases approved sheets to students. */
    public function publish(Collection $sheets, User $by): int
    {
        $published = collect();
        DB::transaction(function () use ($sheets, $by, $published) {
            foreach ($sheets as $sheet) {
                $sheet = ResultSheet::whereKey($sheet->id)->lockForUpdate()->first();
                if ($sheet->status !== 'approved') {
                    throw ValidationException::withMessages(['sheets' => "Only approved results can be published ({$sheet->offering->course->code} is {$sheet->status})."]);
                }
                $sheet->update(['status' => 'published', 'published_at' => now(), 'published_by' => $by->id]);
                StudentResult::where('result_sheet_id', $sheet->id)->whereNull('published_at')->update(['published_at' => now()]);
                $published->push($sheet);
            }
        });
        DB::afterCommit(fn () => $published->each(fn ($s) => ResultsPublished::dispatch($s)));

        return $published->count();
    }

    public function requestAmendment(StudentResult $result, ?array $scores, ?string $remark, string $reason, User $by): ResultAmendment
    {
        if ($result->superseded_at) {
            throw ValidationException::withMessages(['result' => 'Only the current version of a result can be amended.']);
        }
        if (ResultAmendment::where('student_result_id', $result->id)->where('status', 'in_review')->exists()) {
            throw ValidationException::withMessages(['result' => 'An amendment of this result is already waiting for approval.']);
        }
        $sheet = ResultSheet::with(['scale.bands', 'scheme.components'])->findOrFail($result->result_sheet_id);
        $graded = $this->calculator->grade($sheet->scheme, $sheet->scale, $scores, $remark);
        if ($graded['grade'] === null) {
            throw ValidationException::withMessages(['scores' => 'Enter every assessment component, or mark the student absent or incomplete.']);
        }
        if ($graded['scores'] == $result->scores && $graded['remark'] === $result->remark) {
            throw ValidationException::withMessages(['scores' => 'The amendment does not change the result.']);
        }

        return DB::transaction(function () use ($result, $graded, $reason, $by) {
            $amendment = ResultAmendment::create(['student_result_id' => $result->id, 'scores' => $graded['scores'], 'remark' => $graded['remark'], 'reason' => $reason, 'status' => 'in_review', 'requested_by' => $by->id]);
            try {
                $this->workflows->start(self::AMENDMENT_PROCESS, $amendment, $by, $this->context($result->offering));
            } catch (WorkflowException $e) {
                throw ValidationException::withMessages(['result' => $e->getMessage()]);
            }

            return $amendment->refresh();
        });
    }

    public function syncAmendmentFromWorkflow(WorkflowInstance $instance): void
    {
        $amendment = ResultAmendment::find($instance->subject_id);
        if (! $amendment || $amendment->status !== 'in_review') {
            return;
        }
        match ($instance->status) {
            WorkflowInstance::APPROVED => $this->applyAmendment($amendment),
            WorkflowInstance::RETURNED => $amendment->update(['status' => 'returned']),
            WorkflowInstance::REJECTED, WorkflowInstance::CANCELLED => $amendment->update(['status' => 'rejected']),
            default => null,
        };
    }

    /** A new version replaces the current one; the previous values stay on record. */
    private function applyAmendment(ResultAmendment $amendment): void
    {
        $pair = DB::transaction(function () use ($amendment) {
            $amendment = ResultAmendment::whereKey($amendment->id)->lockForUpdate()->first();
            $old = StudentResult::whereKey($amendment->student_result_id)->lockForUpdate()->first();
            if ($amendment->status !== 'in_review' || $old->superseded_at) {
                return null;
            }
            $sheet = ResultSheet::with(['scale.bands', 'scheme.components'])->findOrFail($old->result_sheet_id);
            $graded = $this->calculator->grade($sheet->scheme, $sheet->scale, $amendment->scores, $amendment->remark);
            $new = StudentResult::create(collect($old->getAttributes())->only([
                'student_id', 'course_id', 'course_offering_id', 'result_sheet_id', 'academic_session_id', 'semester_id', 'level', 'credit_units',
            ])->all() + [
                'scores' => $graded['scores'], 'remark' => $graded['remark'], 'total' => $graded['total'], 'grade' => $graded['grade'], 'point' => $graded['point'], 'passed' => $graded['passed'],
                'version' => $old->version + 1, 'supersedes_id' => $old->id, 'amendment_id' => $amendment->id, 'published_at' => $old->published_at ? now() : null,
            ]);
            $old->update(['superseded_at' => now()]);
            $amendment->update(['status' => 'applied', 'applied_at' => now(), 'new_result_id' => $new->id]);

            return [$old->refresh(), $new];
        });
        if ($pair) {
            DB::afterCommit(fn () => ResultAmended::dispatch(...$pair));
        }
    }

    private function context(CourseOffering $offering): array
    {
        $offering->loadMissing('orgUnit.parent', 'course');

        return ['department' => $offering->orgUnit?->code, 'faculty' => $offering->orgUnit?->parent?->code, 'course' => $offering->course->code];
    }
}
