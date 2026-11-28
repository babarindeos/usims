<?php

namespace App\Modules\Graduation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Graduation\Models\DegreeAward;
use App\Modules\Graduation\Models\GraduationCandidate;
use App\Modules\Graduation\Models\GraduationClearance;
use App\Modules\Graduation\Models\GraduationList;
use App\Modules\Graduation\Services\GraduationService;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Programmes\Models\Programme;
use App\Modules\Registry\Models\Student;
use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Graduation eligibility, clearance, graduating lists and awards (PRD 14.1 to 14.3). */
class GraduationController extends Controller
{
    public function __construct(private GraduationService $graduation, private AccessService $access) {}

    public function eligibility(Student $student): JsonResponse
    {
        Gate::authorize('graduation.view', $student);

        return response()->json(['data' => $this->graduation->eligibility($student) + ['candidate' => $this->candidateOf($student)]]);
    }

    /** The student's own view: what is left before graduation, clearance progress and the award. */
    public function mine(Request $request): JsonResponse
    {
        Gate::authorize('results.own');
        $student = Student::with('programme')->where('person_id', $request->user()->person_id)->latest('id')->first()
            ?? throw ValidationException::withMessages(['student' => 'No student record is linked to this account.']);

        return response()->json(['data' => $this->graduation->eligibility($student) + [
            'student' => ['matric_no' => $student->matric_no, 'programme' => $student->programme->name, 'level' => $student->current_level, 'status' => $student->status],
            'candidate' => $this->candidateOf($student),
        ]]);
    }

    public function candidates(Request $request): JsonResponse
    {
        Gate::authorize('graduation.view');
        $query = GraduationCandidate::with(['student.person', 'student.programme', 'session', 'list', 'clearances'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('session'), fn ($q, $s) => $q->where('academic_session_id', (int) $s))
            ->when($request->query('list'), fn ($q, $l) => $q->whereHas('list', fn ($w) => $w->where('uuid', $l)))
            ->when(trim((string) $request->query('q')), fn ($q, $t) => $q->whereHas('student', fn ($s) => $s->where('matric_no', 'ilike', "%{$t}%")
                ->orWhereHas('person', fn ($p) => $p->where('surname', 'ilike', "%{$t}%")->orWhere('first_name', 'ilike', "%{$t}%"))));
        $this->scopeStudents($request, 'graduation.view', $query);
        $page = $query->orderByDesc('id')->paginate(min((int) $request->query('per_page', 50), 200));

        return response()->json(['data' => collect($page->items())->map(fn ($c) => $this->candidate($c)), 'meta' => $this->meta($page)]);
    }

    public function showCandidate(GraduationCandidate $candidate): JsonResponse
    {
        Gate::authorize('graduation.view', $candidate);

        return response()->json(['data' => $this->candidate($candidate->load(['student.person', 'student.programme', 'session', 'list', 'clearances.unit', 'clearances.orgUnit', 'clearances.actions.user', 'award']), true)]);
    }

    public function nominate(Request $request): JsonResponse
    {
        $data = $request->validate(['student_id' => ['required', 'string', 'exists:students,uuid'], 'session_id' => ['required', 'integer', 'exists:academic_sessions,id']]);
        $student = Student::where('uuid', $data['student_id'])->firstOrFail();
        Gate::authorize('graduation.manage', $student);
        $candidate = $this->graduation->nominate($student, AcademicSession::findOrFail($data['session_id']), $request->user());

        return response()->json(['data' => $this->candidate($candidate->load(['student.person', 'student.programme', 'session', 'list', 'clearances']))], 201);
    }

    public function nominateMany(Request $request): JsonResponse
    {
        Gate::authorize('graduation.manage');
        $data = $request->validate([
            'session_id' => ['required', 'integer', 'exists:academic_sessions,id'], 'programme_id' => ['nullable', 'string', 'exists:programmes,uuid'],
            'min_level' => ['nullable', 'integer', 'min:100', 'max:900'],
        ]);
        $programme = isset($data['programme_id']) ? Programme::where('uuid', $data['programme_id'])->firstOrFail() : null;
        if ($programme) {
            Gate::authorize('graduation.manage', $programme->orgUnit);
        }
        $scope = $this->access->allowsGlobally($request->user(), 'graduation.manage') ? null
            : $this->access->restrictToOrgUnits($request->user(), 'graduation.manage', Programme::query()->select('id'), 'org_unit_id')->pluck('id');

        return response()->json(['data' => $this->graduation->nominateMany(AcademicSession::findOrFail($data['session_id']), $programme?->id, $data['min_level'] ?? null, $request->user(), $scope)]);
    }

    public function withdraw(Request $request, GraduationCandidate $candidate): JsonResponse
    {
        Gate::authorize('graduation.manage', $candidate);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->graduation->withdraw($candidate, $data['reason']);

        return response()->json(['data' => $this->candidate($candidate->refresh()->load(['student.person', 'student.programme', 'session', 'list', 'clearances']))]);
    }

    /** Clearances waiting on the offices the user clears for. */
    public function clearances(Request $request): JsonResponse
    {
        Gate::authorize('graduation.clear');
        $query = GraduationClearance::with(['unit', 'orgUnit', 'candidate.student.person', 'candidate.student.programme', 'candidate.session'])
            ->whereHas('candidate', fn ($q) => $q->whereIn('status', ['clearance', 'cleared']))
            ->when($request->query('status', 'pending'), fn ($q, $s) => $s === 'all' ? $q : $q->where('status', $s));
        if (! $this->access->allowsGlobally($request->user(), 'graduation.clear')) {
            $this->access->restrictToOrgUnits($request->user(), 'graduation.clear', $query, 'org_unit_id');
        }
        $page = $query->orderBy('id')->paginate(100);

        return response()->json(['data' => collect($page->items())->map(fn (GraduationClearance $c) => [
            'id' => $c->id, 'unit' => $c->unit->name, 'office' => $c->orgUnit?->name, 'status' => $c->status, 'remarks' => $c->remarks, 'instructions' => $c->unit->instructions,
            'candidate' => ['id' => $c->candidate->uuid, 'matric_no' => $c->candidate->student->matric_no, 'name' => $c->candidate->student->person->fullName(),
                'programme' => $c->candidate->student->programme->name, 'session' => $c->candidate->session->name],
            'decided_at' => $c->decided_at?->toIso8601String(),
        ]), 'meta' => $this->meta($page)]);
    }

    public function decide(Request $request, GraduationClearance $clearance): JsonResponse
    {
        Gate::authorize('graduation.clear', $clearance);
        $data = $request->validate(['status' => ['required', Rule::in(['cleared', 'refused'])], 'remarks' => ['nullable', 'string', 'max:1000']]);
        $this->graduation->decideClearance($clearance, $data['status'], $data['remarks'] ?? null, $request->user());

        return response()->json(['data' => ['id' => $clearance->id, 'status' => $clearance->refresh()->status, 'candidate_status' => $clearance->candidate->refresh()->status]]);
    }

    public function lists(Request $request): JsonResponse
    {
        Gate::authorize('graduation.view');
        $query = GraduationList::with(['session', 'orgUnit'])->withCount('candidates')->when($request->query('session'), fn ($q, $s) => $q->where('academic_session_id', (int) $s));

        return response()->json(['data' => $query->orderByDesc('id')->get()->map(fn ($l) => $this->listRow($l))]);
    }

    public function createList(Request $request): JsonResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'integer', 'exists:academic_sessions,id'], 'faculty_id' => ['nullable', 'string', 'exists:org_units,uuid'],
            'title' => ['required', 'string', 'max:255'], 'award_date' => ['nullable', 'date'],
        ]);
        $faculty = isset($data['faculty_id']) ? OrgUnit::where('uuid', $data['faculty_id'])->firstOrFail() : null;
        $faculty ? Gate::authorize('graduation.manage', $faculty) : Gate::authorize('graduation.manage');
        if (! $faculty && ! $this->access->allowsGlobally($request->user(), 'graduation.manage')) {
            throw ValidationException::withMessages(['faculty_id' => 'Choose your faculty; a university-wide list needs university-wide access.']);
        }
        $list = $this->graduation->createList(AcademicSession::findOrFail($data['session_id']), $faculty, $data['title'], $data['award_date'] ?? null, $request->user());

        return response()->json(['data' => $this->listRow($list->load(['session', 'orgUnit'])->loadCount('candidates'))], 201);
    }

    public function showList(Request $request, GraduationList $list): JsonResponse
    {
        Gate::authorize('graduation.view', $list);

        return $this->presentList($request, $list);
    }

    public function addToList(Request $request, GraduationList $list): JsonResponse
    {
        Gate::authorize('graduation.manage', $list);
        $data = $request->validate(['candidates' => ['required', 'array', 'min:1', 'max:2000'], 'candidates.*' => ['string']]);
        $this->graduation->addCandidates($list, $data['candidates']);

        return $this->presentList($request, $list);
    }

    public function removeFromList(Request $request, GraduationList $list, GraduationCandidate $candidate): JsonResponse
    {
        Gate::authorize('graduation.manage', $list);
        $this->graduation->removeCandidate($list, $candidate);

        return $this->presentList($request, $list);
    }

    public function submitList(Request $request, GraduationList $list): JsonResponse
    {
        Gate::authorize('graduation.manage', $list);
        $this->graduation->submit($list, $request->user());

        return $this->presentList($request, $list->refresh());
    }

    public function awards(Request $request): JsonResponse
    {
        Gate::authorize('graduation.view');
        $query = DegreeAward::with(['student.person', 'session'])
            ->when($request->query('session'), fn ($q, $s) => $q->where('academic_session_id', (int) $s))
            ->when(trim((string) $request->query('q')), fn ($q, $t) => $q->where(fn ($w) => $w->where('award_no', 'ilike', "%{$t}%")->orWhereHas('student', fn ($s) => $s->where('matric_no', 'ilike', "%{$t}%"))));
        if (! $this->access->allowsGlobally($request->user(), 'graduation.view')) {
            $query->whereIn('programme_id', $this->access->restrictToOrgUnits($request->user(), 'graduation.view', Programme::query()->select('id'), 'org_unit_id'));
        }
        $page = $query->orderBy('award_no')->paginate(min((int) $request->query('per_page', 100), 500));

        return response()->json(['data' => collect($page->items())->map(fn ($a) => $this->award($a)), 'meta' => $this->meta($page)]);
    }

    public function certificate(Request $request, DegreeAward $award): JsonResponse
    {
        Gate::authorize('graduation.certify', $award);

        return response()->json(['data' => $this->award($this->graduation->issueCertificate($award, $request->user())->load(['student.person', 'session']))]);
    }

    private function presentList(Request $request, GraduationList $list): JsonResponse
    {
        $list->load(['session', 'orgUnit'])->loadCount('candidates');
        $workflow = WorkflowInstance::where('subject_type', $list->getMorphClass())->where('subject_id', $list->id)->with(['currentStage', 'actions.user', 'actions.stage'])->latest('id')->first();
        $candidates = $list->candidates()->with(['student.person', 'student.programme', 'session', 'clearances', 'award'])->get()->sortBy(fn ($c) => $c->student->matric_no)->values();
        $classes = $candidates->countBy(fn ($c) => $c->degree_class ?? 'Unclassified');

        return response()->json(['data' => $this->listRow($list) + [
            'candidates' => $candidates->map(fn ($c) => $this->candidate($c)),
            'classes' => $classes,
            'workflow' => $workflow ? ['id' => $workflow->uuid, 'reference' => $workflow->reference, 'status' => $workflow->status, 'current_stage' => $workflow->currentStage?->name,
                'actions' => $workflow->actions->map(fn ($a) => ['action' => $a->action, 'stage' => $a->stage?->name, 'by' => $a->user?->name, 'remarks' => $a->remarks, 'at' => $a->created_at->toIso8601String()])->values()] : null,
            'can' => ['edit' => $list->isEditable() && $request->user()->can('graduation.manage', $list)],
        ]]);
    }

    private function listRow(GraduationList $l): array
    {
        return [
            'id' => $l->uuid, 'title' => $l->title, 'status' => $l->status, 'session' => ['id' => $l->academic_session_id, 'name' => $l->session->name],
            'faculty' => $l->orgUnit ? ['id' => $l->orgUnit->uuid, 'name' => $l->orgUnit->name] : null, 'award_date' => $l->award_date?->toDateString(),
            'candidates' => $l->candidates_count ?? null, 'submitted_at' => $l->submitted_at?->toIso8601String(), 'approved_at' => $l->approved_at?->toIso8601String(),
        ];
    }

    private function candidate(GraduationCandidate $c, bool $full = false): array
    {
        $row = [
            'id' => $c->uuid, 'status' => $c->status, 'cgpa' => $c->cgpa, 'degree_class' => $c->degree_class, 'units_earned' => $c->units_earned,
            'student' => ['id' => $c->student->uuid, 'matric_no' => $c->student->matric_no, 'name' => $c->student->person->fullName(), 'programme' => $c->student->programme->name],
            'session' => $c->session->name, 'list' => $c->list ? ['id' => $c->list->uuid, 'title' => $c->list->title, 'status' => $c->list->status] : null,
            'clearance' => ['cleared' => $c->clearances->where('status', 'cleared')->count(), 'refused' => $c->clearances->where('status', 'refused')->count(), 'total' => $c->clearances->count()],
            'award' => $c->relationLoaded('award') && $c->award ? ['award_no' => $c->award->award_no, 'certificate_no' => $c->award->certificate_no] : null,
            'withdrawn_reason' => $c->withdrawn_reason,
        ];
        if ($full) {
            $row['eligibility'] = $c->eligibility;
            $row['clearances'] = $c->clearances->map(fn ($x) => [
                'id' => $x->id, 'unit' => $x->unit->name, 'office' => $x->orgUnit?->name, 'status' => $x->status, 'remarks' => $x->remarks, 'decided_at' => $x->decided_at?->toIso8601String(),
                'history' => $x->actions->map(fn ($a) => ['from' => $a->from_status, 'to' => $a->to_status, 'remarks' => $a->remarks, 'by' => $a->user?->name, 'at' => $a->created_at->toIso8601String()])->values(),
            ])->values();
        }

        return $row;
    }

    private function candidateOf(Student $student): ?array
    {
        $c = GraduationCandidate::with(['student.person', 'student.programme', 'session', 'list', 'clearances.unit', 'clearances.orgUnit', 'clearances.actions.user', 'award'])
            ->where('student_id', $student->id)->where('status', '!=', 'withdrawn')->latest('id')->first();

        return $c ? $this->candidate($c, true) : null;
    }

    private function award(DegreeAward $a): array
    {
        return [
            'id' => $a->uuid, 'award_no' => $a->award_no, 'award' => $a->award, 'programme' => $a->programme_name, 'degree_class' => $a->degree_class, 'cgpa' => $a->cgpa,
            'awarded_on' => $a->awarded_on->toDateString(), 'session' => $a->session->name, 'certificate_no' => $a->certificate_no,
            'student' => ['id' => $a->student->uuid, 'matric_no' => $a->student->matric_no, 'name' => $a->student->person->fullName()],
        ];
    }

    private function scopeStudents(Request $request, string $permission, Builder $query): void
    {
        if (! $this->access->allowsGlobally($request->user(), $permission)) {
            $programmes = $this->access->restrictToOrgUnits($request->user(), $permission, Programme::query()->select('id'), 'org_unit_id');
            $query->whereHas('student', fn ($s) => $s->whereIn('programme_id', $programmes));
        }
    }

    private function meta($page): array
    {
        return ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()];
    }
}
