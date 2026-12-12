<?php

namespace App\Modules\Registration\Services;

use App\Modules\Curriculum\Models\CourseRequisite;
use App\Modules\Curriculum\Models\CurriculumCourse;
use App\Modules\Finance\Services\FeeClearance;
use App\Modules\Institution\Models\Semester;
use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Registration\Models\CourseRegistrationItem;
use App\Modules\Registration\Models\RegistrationPolicy;
use App\Modules\Registry\Models\Student;
use App\Modules\Results\Services\AcademicRecord;
use Illuminate\Support\Collection;

/**
 * The configurable rules of course registration (PRD 11.2 to 11.4): which policy applies, whether a
 * student may register now, and which courses they may choose. Nothing here changes data.
 */
class RegistrationRules
{
    public function __construct(private FeeClearance $fees) {}

    /** Most specific active policy: programme and level, programme, level, then the default row. */
    public function policy(Student $student): RegistrationPolicy
    {
        $policy = RegistrationPolicy::where('active', true)
            ->where(fn ($q) => $q->whereNull('programme_id')->orWhere('programme_id', $student->programme_id))
            ->where(fn ($q) => $q->whereNull('level')->orWhere('level', $student->current_level))
            ->get()->sortByDesc(fn ($p) => ($p->programme_id ? 2 : 0) + ($p->level ? 1 : 0))->first();

        return $policy ?? new RegistrationPolicy(['name' => 'Built-in default', 'fee_requirement' => 'first_installment', 'require_curriculum' => true, 'include_outstanding' => true]);
    }

    /** Credit limits: the policy's, else the curriculum version's. */
    public function limits(Student $student): array
    {
        $policy = $this->policy($student);
        $curriculum = $student->curriculum;

        return [
            'min' => $policy->min_units ?? $curriculum?->min_semester_units,
            'max' => $policy->max_units ?? $curriculum?->max_semester_units,
        ];
    }

    /**
     * Every eligibility check with its outcome, for the student to see.
     *
     * @return list<array{check: string, passed: bool, detail: string}>
     */
    public function eligibility(Student $student, Semester $semester, string $window = 'registration'): array
    {
        $student->loadMissing(['curriculum']);
        $session = $semester->session;
        $policy = $this->policy($student);
        [$opens, $closes] = $window === 'add_drop'
            ? [$semester->add_drop_opens_on, $semester->add_drop_closes_on]
            : [$semester->registration_opens_on, $semester->registration_closes_on];
        $label = $window === 'add_drop' ? 'Add/drop period' : 'Registration window';
        $fees = $this->fees->check($student->id, $session->id, $policy->fee_requirement);

        $checks = [
            ['check' => 'Student status', 'passed' => in_array($student->status, ['matriculated', 'active'], true), 'detail' => "Your record is {$student->status}."],
            ['check' => 'Session open for course registration', 'passed' => $session->course_registration_status === 'open', 'detail' => "{$session->name} course registration is {$session->course_registration_status}."],
            ['check' => 'Semester', 'passed' => $semester->status !== 'closed', 'detail' => "{$semester->name} is {$semester->status}."],
            ['check' => $label, 'passed' => $opens && $closes && today()->between($opens, $closes),
                'detail' => $opens && $closes ? sprintf('%s to %s.', $opens->toFormattedDateString(), $closes->toFormattedDateString()) : 'Dates have not been set for this semester.'],
            ['check' => 'School fees', 'passed' => $fees['met'], 'detail' => $fees['detail']],
            ['check' => 'Curriculum assigned', 'passed' => ! $policy->require_curriculum || $student->curriculum_version_id !== null,
                'detail' => $student->curriculum ? $student->curriculum->title : 'No curriculum is assigned to your record; contact your department.'],
            ['check' => 'Level', 'passed' => (bool) $student->current_level, 'detail' => $student->current_level ? "{$student->current_level} level." : 'Your level is not set.'],
        ];

        return $checks;
    }

    public function eligible(array $checks): bool
    {
        return collect($checks)->every(fn ($c) => $c['passed']);
    }

    /** Course ids the student has registered in earlier semesters (results arrive in M6). */
    public function taken(Student $student, ?int $exceptSemesterId = null): Collection
    {
        return CourseRegistrationItem::query()->where('status', 'registered')
            ->whereHas('registration', fn ($q) => $q->where('student_id', $student->id)->where('status', 'approved')
                ->when($exceptSemesterId, fn ($w) => $w->where('semester_id', '!=', $exceptSemesterId)))
            ->pluck('course_id')->unique()->values();
    }

    /**
     * Courses the student may take this semester: their level's courses for this semester from the
     * curriculum, plus lower-level ones not yet taken, each matched to a published offering.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function catalogue(Student $student, Semester $semester): Collection
    {
        if (! $student->curriculum_version_id) {
            return collect();
        }
        $policy = $this->policy($student);
        $taken = $this->taken($student, $semester->id)->flip();
        // A failed course is not done: it comes back (as outstanding when from a lower level).
        $record = app(AcademicRecord::class);
        $failed = $record->failedCourseIds($student)->flip();
        $done = $taken->diffKeys($failed);
        $satisfied = $policy->prerequisite_basis === 'passed' ? $record->passedCourseIds($student)->flip() : $taken;
        $level = (int) $student->current_level;

        $mapped = CurriculumCourse::with(['course', 'electiveGroup'])
            ->where('curriculum_version_id', $student->curriculum_version_id)
            ->where('semester_sequence', $semester->sequence)
            ->where(fn ($q) => $q->where('level', $level)->when($policy->include_outstanding,
                fn ($w) => $w->orWhere(fn ($x) => $x->where('level', '<', $level)->whereIn('category', ['core', 'general_studies', 'required_elective']))))
            ->orderBy('level')->get();

        $offerings = CourseOffering::with('programmes')->where('semester_id', $semester->id)->where('status', 'published')
            ->whereIn('course_id', $mapped->pluck('course_id'))->get()->groupBy('course_id');
        $requisites = CourseRequisite::whereIn('course_id', $mapped->pluck('course_id'))->with('requiredCourse')->get()->groupBy('course_id');
        $seats = CourseRegistrationItem::whereIn('course_offering_id', $offerings->flatten()->pluck('id'))->where('status', '!=', 'dropped')
            ->whereHas('registration', fn ($q) => $q->whereIn('status', ['in_review', 'approved']))
            ->selectRaw('course_offering_id, count(*) as n')->groupBy('course_offering_id')->pluck('n', 'course_offering_id');

        return $mapped->map(function (CurriculumCourse $cc) use ($student, $level, $done, $satisfied, $offerings, $requisites, $seats) {
            $outstanding = $cc->level < $level;
            if ($outstanding && $done->has($cc->course_id)) {
                return null;
            }
            $offering = ($offerings[$cc->course_id] ?? collect())
                ->sortByDesc(fn ($o) => $o->programmes->contains(fn ($p) => $p->programme_id === $student->programme_id && $p->level === $cc->level))->first();
            $prereqs = ($requisites[$cc->course_id] ?? collect())->where('type', 'prerequisite');
            $missing = $prereqs->reject(fn ($r) => $satisfied->has($r->required_course_id))->map(fn ($r) => $r->requiredCourse->code)->values();
            $used = $offering ? (int) ($seats[$offering->id] ?? 0) : 0;
            $reason = match (true) {
                $done->has($cc->course_id) => 'Already taken in an earlier semester.',
                ! $offering => 'Not offered this semester.',
                $missing->isNotEmpty() => 'Needs '.$missing->join(', ').' first.',
                $offering->capacity !== null && $used >= $offering->capacity => 'Class is full.',
                default => null,
            };

            return [
                'course_id' => $cc->course_id, 'code' => $cc->course->code, 'title' => $cc->course->title, 'units' => (int) $cc->credit_units,
                'level' => (int) $cc->level, 'category' => $outstanding ? 'outstanding' : $cc->category,
                'elective_group' => $cc->electiveGroup ? ['code' => $cc->electiveGroup->code, 'name' => $cc->electiveGroup->name, 'min_units' => $cc->electiveGroup->min_units, 'max_units' => $cc->electiveGroup->max_units] : null,
                'corequisites' => ($requisites[$cc->course_id] ?? collect())->where('type', 'corequisite')->map(fn ($r) => ['course_id' => $r->required_course_id, 'code' => $r->requiredCourse->code])->values()->all(),
                'offering' => $offering ? ['id' => $offering->uuid, 'pk' => $offering->id, 'group' => $offering->group_code, 'capacity' => $offering->capacity, 'taken' => $used] : null,
                'available' => $reason === null, 'reason' => $reason,
                'compulsory' => in_array($outstanding ? 'core' : $cc->category, ['core', 'general_studies'], true),
            ];
        })->filter()->values();
    }
}
