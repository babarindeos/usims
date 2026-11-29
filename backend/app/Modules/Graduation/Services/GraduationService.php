<?php

namespace App\Modules\Graduation\Services;

use App\Modules\Finance\Services\FeeClearance;
use App\Modules\Graduation\Events\DegreeAwarded;
use App\Modules\Graduation\Models\DegreeAward;
use App\Modules\Graduation\Models\GraduationCandidate;
use App\Modules\Graduation\Models\GraduationClearance;
use App\Modules\Graduation\Models\GraduationClearanceUnit;
use App\Modules\Graduation\Models\GraduationList;
use App\Modules\Graduation\Models\GraduationPolicy;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\IdentifierService;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Institution\Models\Setting;
use App\Modules\Registration\Services\RegistrationService;
use App\Modules\Registry\Models\Student;
use App\Modules\Registry\Services\StudentService;
use App\Modules\Results\Models\StudentResult;
use App\Modules\Results\Services\AcademicRecord;
use App\Modules\Workflow\Exceptions\WorkflowException;
use App\Modules\Workflow\Models\WorkflowInstance;
use App\Modules\Workflow\Services\WorkflowEngine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Graduation (PRD 14.1 to 14.3): eligibility from the approved academic record and the programme's
 * graduation policy, clearance by the configured units, graduating lists approved through the
 * `graduation_list` workflow, and the degree awards that approval produces.
 */
class GraduationService
{
    public const PROCESS = 'graduation_list';

    public const DEFAULT_AWARD_FORMAT = '{YEAR}/{PROG}/{SEQ:4}';

    public const DEFAULT_CERTIFICATE_FORMAT = 'CERT/{YEAR}/{SEQ:6}';

    public function __construct(
        private AcademicRecord $record,
        private FeeClearance $fees,
        private RegistrationService $registrations,
        private WorkflowEngine $workflows,
        private IdentifierService $identifiers,
        private StudentService $students,
    ) {}

    public function policyFor(int $programmeId): GraduationPolicy
    {
        return GraduationPolicy::with('scheme.classes')->where('active', true)->where('programme_id', $programmeId)->first()
            ?? GraduationPolicy::with('scheme.classes')->where('active', true)->whereNull('programme_id')->first()
            ?? throw ValidationException::withMessages(['policy' => 'No graduation policy covers this programme. Add one under Graduation configuration.']);
    }

    /**
     * Every requirement with whether it is met. Uses approved results (published or not), since senate
     * approval of the graduating list comes after results are approved.
     *
     * @return array{eligible: bool, checks: array<int, array{check: string, passed: bool, detail: string}>, cgpa: ?float, degree_class: ?string, units_earned: int}
     */
    public function eligibility(Student $student): array
    {
        $student->loadMissing('programme');
        $summary = $this->record->summary($student, false);
        $checks = [];
        $add = function (string $check, bool $passed, string $detail) use (&$checks) {
            $checks[] = ['check' => $check, 'passed' => $passed, 'detail' => $detail];
        };

        $add('Student status', in_array($student->status, ['active', 'matriculated'], true), "The record is {$student->status}.");
        try {
            $policy = $this->policyFor($student->programme_id);
        } catch (ValidationException $e) {
            $add('Graduation policy', false, $e->getMessage());

            return ['eligible' => false, 'checks' => $checks, 'cgpa' => $summary['cgpa'], 'degree_class' => null, 'units_earned' => $summary['units_earned']];
        }

        $grad = $summary['graduation'];
        $add('Curriculum requirements', $grad['eligible'], $grad['eligible'] ? "Earned {$grad['units_earned']} of {$grad['units_required']} credit units and passed every compulsory course." : implode(' ', $grad['reasons']));
        $failed = collect($summary['failed'])->pluck('code');
        $add('No failed courses outstanding', $failed->isEmpty(), $failed->isEmpty() ? 'Every attempted course has been passed.' : 'Not yet passed: '.$failed->join(', ').'.');
        $incomplete = collect($summary['semesters'])->flatMap(fn ($s) => $s['courses'])->where('grade', 'I')->pluck('code');
        $add('No incomplete results', $incomplete->isEmpty(), $incomplete->isEmpty() ? 'No result is marked incomplete.' : 'Incomplete: '.$incomplete->join(', ').'.');

        $resulted = StudentResult::current()->where('student_id', $student->id)->pluck('course_offering_id')->flip();
        $pending = $this->registrations->registeredOfferingsFor($student->id)->reject(fn ($r) => $resulted->has($r['offering_id']))->pluck('code')->unique();
        $add('Results approved for every registered course', $pending->isEmpty(), $pending->isEmpty() ? 'All registered courses have approved results.' : 'Awaiting approved results: '.$pending->join(', ').'.');

        if ($policy->min_cgpa !== null) {
            $add('Minimum CGPA', ($summary['cgpa'] ?? 0) >= $policy->min_cgpa, sprintf('CGPA %s; at least %.2f is required.', $summary['cgpa'] === null ? 'none' : number_format($summary['cgpa'], 2), $policy->min_cgpa));
        }
        if ($policy->min_semesters) {
            $count = count($summary['semesters']);
            $add('Programme duration', $count >= $policy->min_semesters, "{$count} semester(s) with approved results; at least {$policy->min_semesters} are required.");
        }
        if ($policy->require_fees_cleared) {
            $owed = $this->fees->outstanding($student->id);
            $add('Fees cleared', $owed <= 0, $owed <= 0 ? 'No unpaid fees.' : 'Unpaid balance of '.number_format($owed, 2).' across invoices.');
        }

        return [
            'eligible' => collect($checks)->every(fn ($c) => $c['passed']),
            'checks' => $checks,
            'cgpa' => $summary['cgpa'],
            'degree_class' => $policy->scheme->classFor($summary['cgpa']),
            'units_earned' => $summary['units_earned'],
        ];
    }

    public function nominate(Student $student, AcademicSession $session, User $by): GraduationCandidate
    {
        if (GraduationCandidate::where('student_id', $student->id)->where('status', '!=', 'withdrawn')->exists()) {
            throw ValidationException::withMessages(['student' => "{$student->matric_no} is already a graduation candidate."]);
        }
        $check = $this->eligibility($student);
        if (! $check['eligible']) {
            $unmet = collect($check['checks'])->reject(fn ($c) => $c['passed'])->map(fn ($c) => "{$c['check']}: {$c['detail']}")->values()->all();
            throw ValidationException::withMessages(['student' => array_merge(["{$student->matric_no} does not yet meet the graduation requirements."], $unmet)]);
        }

        return DB::transaction(function () use ($student, $session, $by, $check) {
            $candidate = GraduationCandidate::create([
                'student_id' => $student->id, 'academic_session_id' => $session->id, 'status' => 'clearance', 'cgpa' => $check['cgpa'],
                'degree_class' => $check['degree_class'], 'units_earned' => $check['units_earned'], 'eligibility' => $check['checks'], 'nominated_by' => $by->id,
            ]);
            $programmeUnit = $student->programme()->with('orgUnit.parent')->first()->orgUnit;
            foreach (GraduationClearanceUnit::where('active', true)->orderBy('sort_order')->orderBy('id')->get() as $unit) {
                $orgUnit = match ($unit->target) {
                    'department' => $programmeUnit,
                    'faculty' => $programmeUnit?->parent,
                    default => $unit->orgUnit,
                };
                $clearance = $candidate->clearances()->create(['graduation_clearance_unit_id' => $unit->id, 'org_unit_id' => $orgUnit?->id, 'status' => 'pending']);
                $clearance->actions()->create(['to_status' => 'pending', 'remarks' => 'Nominated for graduation', 'user_id' => $by->id]);
            }
            $this->refreshClearance($candidate);

            return $candidate->refresh();
        });
    }

    /**
     * Nominates every eligible active student of a programme (or all programmes) at the given level or above.
     *
     * @return array{nominated: int, not_eligible: array<int, array{matric_no: string, reasons: string[]}>}
     */
    public function nominateMany(AcademicSession $session, ?int $programmeId, ?int $minLevel, User $by, ?Collection $scope = null): array
    {
        $students = Student::with('programme')->whereIn('status', ['active', 'matriculated'])
            ->when($programmeId, fn ($q) => $q->where('programme_id', $programmeId))
            ->when($minLevel, fn ($q) => $q->where('current_level', '>=', $minLevel))
            ->when($scope, fn ($q) => $q->whereIn('programme_id', $scope))
            ->whereNotIn('id', GraduationCandidate::where('status', '!=', 'withdrawn')->select('student_id'))
            ->orderBy('matric_no')->get();
        $nominated = 0;
        $notEligible = [];
        foreach ($students as $student) {
            $check = $this->eligibility($student);
            if (! $check['eligible']) {
                $notEligible[] = ['matric_no' => $student->matric_no, 'reasons' => collect($check['checks'])->reject(fn ($c) => $c['passed'])->map(fn ($c) => $c['check'])->values()->all()];

                continue;
            }
            $this->nominate($student, $session, $by);
            $nominated++;
        }

        return ['nominated' => $nominated, 'not_eligible' => $notEligible];
    }

    public function decideClearance(GraduationClearance $clearance, string $to, ?string $remarks, User $by): GraduationClearance
    {
        $candidate = $clearance->candidate;
        if (! in_array($candidate->status, ['clearance', 'cleared'], true)) {
            throw ValidationException::withMessages(['clearance' => "The candidate is {$candidate->status}; clearance can no longer change."]);
        }
        if ($to === 'refused' && ! trim((string) $remarks)) {
            throw ValidationException::withMessages(['remarks' => 'Say what the student must resolve.']);
        }
        DB::transaction(function () use ($clearance, $to, $remarks, $by) {
            $from = $clearance->status;
            $clearance->update(['status' => $to, 'remarks' => $remarks, 'decided_by' => $by->id, 'decided_at' => now()]);
            $clearance->actions()->create(['from_status' => $from, 'to_status' => $to, 'remarks' => $remarks, 'user_id' => $by->id]);
            $this->refreshClearance($clearance->candidate);
        });

        return $clearance->refresh();
    }

    public function withdraw(GraduationCandidate $candidate, string $reason): GraduationCandidate
    {
        if ($candidate->status === 'awarded') {
            throw ValidationException::withMessages(['candidate' => 'An awarded degree is not withdrawn here.']);
        }
        if ($candidate->list && ! $candidate->list->isEditable()) {
            throw ValidationException::withMessages(['candidate' => 'The candidate is on a list under approval. Return the list first.']);
        }
        $candidate->update(['status' => 'withdrawn', 'withdrawn_reason' => $reason, 'graduation_list_id' => null]);

        return $candidate;
    }

    public function createList(AcademicSession $session, ?OrgUnit $faculty, string $title, ?string $awardDate, User $by): GraduationList
    {
        return GraduationList::create(['academic_session_id' => $session->id, 'org_unit_id' => $faculty?->id, 'title' => $title, 'award_date' => $awardDate, 'created_by' => $by->id, 'status' => 'draft']);
    }

    /** @param string[] $uuids */
    public function addCandidates(GraduationList $list, array $uuids): GraduationList
    {
        $this->mustEdit($list);
        $candidates = GraduationCandidate::with('student.programme.orgUnit')->whereIn('uuid', $uuids)->get();
        foreach ($candidates as $c) {
            if ($c->status !== 'cleared') {
                throw ValidationException::withMessages(['candidates' => "{$c->student->matric_no} is {$c->status}; only fully cleared candidates can be listed."]);
            }
            if ($c->academic_session_id !== $list->academic_session_id) {
                throw ValidationException::withMessages(['candidates' => "{$c->student->matric_no} was nominated for another session."]);
            }
            if ($list->org_unit_id && ! $this->within($c->student->programme->orgUnit, $list->org_unit_id)) {
                throw ValidationException::withMessages(['candidates' => "{$c->student->matric_no} is not in {$list->orgUnit->name}."]);
            }
        }
        GraduationCandidate::whereIn('id', $candidates->pluck('id'))->update(['graduation_list_id' => $list->id, 'status' => 'listed', 'updated_at' => now()]);

        return $list;
    }

    public function removeCandidate(GraduationList $list, GraduationCandidate $candidate): void
    {
        $this->mustEdit($list);
        if ($candidate->graduation_list_id !== $list->id) {
            abort(404);
        }
        $candidate->update(['graduation_list_id' => null, 'status' => 'cleared']);
    }

    /** Eligibility is checked again at submission, since results may have been amended since nomination. */
    public function submit(GraduationList $list, User $by): GraduationList
    {
        $this->mustEdit($list);
        $candidates = $list->candidates()->with('student')->get();
        if ($candidates->isEmpty()) {
            throw ValidationException::withMessages(['list' => 'Add cleared candidates before submitting.']);
        }
        $problems = [];
        foreach ($candidates as $c) {
            $check = $this->eligibility($c->student);
            if (! $check['eligible']) {
                $problems[] = $c->student->matric_no.': '.collect($check['checks'])->reject(fn ($x) => $x['passed'])->pluck('check')->join(', ');
            } else {
                $c->update(['cgpa' => $check['cgpa'], 'degree_class' => $check['degree_class'], 'units_earned' => $check['units_earned'], 'eligibility' => $check['checks']]);
            }
        }
        if ($problems) {
            throw ValidationException::withMessages(['list' => array_merge(['Some candidates no longer meet the requirements. Remove them or resolve the issue:'], $problems)]);
        }
        $returned = WorkflowInstance::where('subject_type', $list->getMorphClass())->where('subject_id', $list->id)->where('status', WorkflowInstance::RETURNED)->first();
        $list->update(['status' => 'in_review', 'submitted_at' => now()]);
        try {
            $returned ? $this->workflows->act($returned, $by, 'resubmit') : $this->workflows->start(self::PROCESS, $list, $by, ['faculty' => $list->orgUnit?->code]);
        } catch (WorkflowException $e) {
            $list->update(['status' => $returned ? 'returned' : 'draft', 'submitted_at' => null]);
            throw ValidationException::withMessages(['list' => $e->getMessage()]);
        }

        return $list->refresh();
    }

    public function syncFromWorkflow(WorkflowInstance $instance): void
    {
        $list = GraduationList::find($instance->subject_id);
        if (! $list || $list->status === 'approved') {
            return;
        }
        match ($instance->status) {
            WorkflowInstance::APPROVED => $this->award($list, $instance),
            WorkflowInstance::RETURNED => $list->update(['status' => 'returned']),
            WorkflowInstance::REJECTED => $this->reject($list),
            WorkflowInstance::CANCELLED => $list->update(['status' => 'draft']),
            default => null,
        };
    }

    public function issueCertificate(DegreeAward $award, ?User $by): DegreeAward
    {
        if ($award->certificate_no) {
            throw ValidationException::withMessages(['award' => "Certificate {$award->certificate_no} was already issued for this award."]);
        }
        DB::transaction(function () use ($award, $by) {
            $award->load('programme', 'session');
            $number = $this->number(Setting::where('key', 'certificate_number_format')->value('value') ?? self::DEFAULT_CERTIFICATE_FORMAT, 'certificate', $award->session, $award->programme->code);
            $award->update(['certificate_no' => $number, 'certificate_issued_at' => now(), 'certificate_issued_by' => $by?->id]);
        });

        return $award->refresh();
    }

    private function award(GraduationList $list, WorkflowInstance $instance): void
    {
        $awards = DB::transaction(function () use ($list, $instance) {
            $list->update(['status' => 'approved', 'approved_at' => now()]);
            $awardedOn = ($list->award_date ?? now())->toDateString();
            $format = Setting::where('key', 'award_number_format')->value('value') ?? self::DEFAULT_AWARD_FORMAT;
            $awards = [];
            foreach ($list->candidates()->with('student.programme.awardType', 'student.person')->where('status', 'listed')->orderBy('id')->get() as $c) {
                $programme = $c->student->programme;
                $awards[] = DegreeAward::create([
                    'graduation_candidate_id' => $c->id, 'student_id' => $c->student_id, 'programme_id' => $programme->id, 'academic_session_id' => $list->academic_session_id,
                    'graduation_list_id' => $list->id, 'award_no' => $this->number($format, 'award', $list->session, $programme->code),
                    'award' => $programme->awardType?->name ?? $programme->name, 'programme_name' => $programme->name,
                    'degree_class' => $c->degree_class, 'degree_class_scheme_id' => $this->policyFor($programme->id)->degree_class_scheme_id, 'cgpa' => $c->cgpa, 'awarded_on' => $awardedOn,
                ]);
                $c->update(['status' => 'awarded']);
                $this->students->graduate($c->student, "Degree awarded on {$list->title} ({$instance->reference})", null);
            }

            return $awards;
        });
        foreach ($awards as $award) {
            DegreeAwarded::dispatch($award);
        }
    }

    private function reject(GraduationList $list): void
    {
        DB::transaction(function () use ($list) {
            $list->update(['status' => 'rejected']);
            $list->candidates()->update(['graduation_list_id' => null, 'status' => 'cleared', 'updated_at' => now()]);
        });
    }

    private function refreshClearance(GraduationCandidate $candidate): void
    {
        if (! in_array($candidate->status, ['clearance', 'cleared'], true)) {
            return;
        }
        $statuses = $candidate->clearances()->pluck('status');
        $candidate->update(['status' => $statuses->every(fn ($s) => $s === 'cleared') ? 'cleared' : 'clearance']);
    }

    private function mustEdit(GraduationList $list): void
    {
        if (! $list->isEditable()) {
            throw ValidationException::withMessages(['list' => "This list is {$list->status} and cannot be changed."]);
        }
    }

    private function within(?OrgUnit $unit, int $ancestorId): bool
    {
        for ($u = $unit; $u; $u = $u->parent) {
            if ($u->id === $ancestorId) {
                return true;
            }
        }

        return false;
    }

    /** Formats like "{YEAR}/{PROG}/{SEQ:4}"; the sequence runs per distinct prefix. Call inside a transaction. */
    private function number(string $format, string $kind, AcademicSession $session, string $programmeCode): string
    {
        if (! preg_match('/\{SEQ:(\d)\}/', $format, $m)) {
            throw ValidationException::withMessages(['format' => "The {$kind} number format needs a {SEQ:n} token."]);
        }
        $tokens = ['{YEAR}' => $session->starts_on->format('Y'), '{SESSION}' => str_replace('/', '-', $session->name), '{PROG}' => preg_replace('/[^A-Z0-9]/', '', strtoupper($programmeCode))];
        $prefix = strtr(substr($format, 0, strpos($format, $m[0])), $tokens);
        $sequence = $this->identifiers->next("{$kind}:{$prefix}");

        return strtr(str_replace($m[0], str_pad((string) $sequence, (int) $m[1], '0', STR_PAD_LEFT), $format), $tokens);
    }
}
