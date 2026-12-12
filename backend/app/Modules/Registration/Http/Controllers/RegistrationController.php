<?php

namespace App\Modules\Registration\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Programmes\Models\Programme;
use App\Modules\Registration\Http\Resources\RegistrationResource;
use App\Modules\Registration\Models\CourseRegistration;
use App\Modules\Registration\Models\RegistrationPolicy;
use App\Modules\Registration\Services\RegistrationRules;
use App\Modules\Registration\Services\RegistrationService;
use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Staff view of registrations, credit-load exceptions, printable forms and registration policies. */
class RegistrationController extends Controller
{
    public function __construct(private RegistrationService $registrations, private RegistrationRules $rules, private AccessService $access) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('registration.view');
        $term = strtoupper(trim((string) $request->query('q')));
        $query = CourseRegistration::with(['student.person', 'student.programme', 'semester', 'session'])->withSum(['items as units' => fn ($q) => $q->where('status', '!=', 'dropped')], 'credit_units')
            ->when($request->query('semester'), fn ($q, $s) => $q->where('semester_id', (int) $s))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('level'), fn ($q, $l) => $q->where('level', (int) $l))
            ->when($request->query('change'), fn ($q, $c) => $q->whereHas('changes', fn ($w) => $w->where('uuid', $c)))
            ->when($request->query('programme'), fn ($q, $p) => $q->whereHas('student.programme', fn ($w) => $w->where('uuid', $p)))
            ->when($term !== '', fn ($q) => $q->whereHas('student', fn ($s) => $s->where('matric_no', $term)->orWhereHas('person', fn ($p) => $p->whereRaw("upper(surname || ' ' || first_name) like ?", ["%{$term}%"]))));
        if (! $this->access->allowsGlobally($request->user(), 'registration.view')) {
            $programmes = $this->access->restrictToOrgUnits($request->user(), 'registration.view', Programme::query()->select('programmes.id'), 'org_unit_id');
            $query->whereHas('student', fn ($s) => $s->whereIn('programme_id', $programmes));
        }
        $page = $query->orderByDesc('id')->paginate(min((int) $request->query('per_page', 50), 200));

        return response()->json([
            'data' => collect($page->items())->map(fn ($r) => [
                'id' => $r->uuid, 'status' => $r->status, 'level' => $r->level, 'units' => (int) $r->units, 'semester' => $r->semester->name, 'session' => $r->session->name,
                'student' => ['matric_no' => $r->student->matric_no, 'name' => $r->student->person->fullName(), 'programme' => $r->student->programme->code],
                'submitted_at' => $r->submitted_at?->toIso8601String(), 'approved_at' => $r->approved_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(CourseRegistration $registration): JsonResponse
    {
        Gate::authorize('registration.view', $registration);
        $registration->load(MyRegistrationController::DETAIL);

        return response()->json(['data' => (new RegistrationResource($registration))->resolve() + [
            'eligibility' => $this->rules->eligibility($registration->student, $registration->semester),
        ]]);
    }

    public function exception(Request $request, CourseRegistration $registration): JsonResponse
    {
        Gate::authorize('registration.override', $registration);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->registrations->grantException($registration, $data['reason'], $request->user());

        return $this->show($registration->refresh());
    }

    /** Printable registration form (PRD 11.7): the student, or staff who may view the registration. */
    public function form(Request $request, CourseRegistration $registration): JsonResponse
    {
        $registration->load(['student.person', 'student.programme.orgUnit.parent', 'semester', 'session', 'items.course', 'history.user']);
        $own = $registration->student->person_id === $request->user()->person_id;
        abort_unless($own || $request->user()->can('registration.view', $registration), 404);
        $s = $registration->student;
        $approvals = $registration->history->whereIn('action', ['submitted', 'approved', 'change_applied'])->values();
        $workflow = WorkflowInstance::where('subject_type', $registration->getMorphClass())->where('subject_id', $registration->id)
            ->with('actions.user', 'actions.stage')->latest('id')->first();

        return response()->json(['data' => [
            'id' => $registration->uuid, 'status' => $registration->status,
            'student' => ['name' => $s->person->fullName(), 'matric_no' => $s->matric_no, 'gender' => $s->person->gender, 'email' => $s->person->email, 'phone' => $s->person->phone,
                'programme' => $s->programme->name, 'department' => $s->programme->orgUnit?->name, 'faculty' => $s->programme->orgUnit?->parent?->name, 'level' => $registration->level],
            'session' => $registration->session->name, 'semester' => $registration->semester->name,
            'courses' => $registration->items->where('status', '!=', 'dropped')->sortBy(fn ($i) => $i->course->code)->values()->map(fn ($i) => [
                'code' => $i->course->code, 'title' => $i->course->title, 'units' => $i->credit_units, 'category' => $i->category, 'status' => $i->status,
            ]),
            'total_units' => $registration->units(),
            'approvals' => $workflow ? $workflow->actions->where('action', 'approve')->values()->map(fn ($a) => ['stage' => $a->stage?->name, 'by' => $a->user?->name, 'at' => $a->created_at->toIso8601String()]) : [],
            'submitted_at' => $registration->submitted_at?->toIso8601String(), 'approved_at' => $registration->approved_at?->toIso8601String(),
            'history' => $approvals->map(fn ($h) => ['action' => $h->action, 'at' => $h->created_at->toIso8601String()]),
        ]]);
    }

    public function policies(): JsonResponse
    {
        Gate::authorize('registration.view');

        return response()->json(['data' => RegistrationPolicy::with('programme')->orderByRaw('programme_id nulls first, level nulls first')->get()->map(fn ($p) => $this->policy($p))]);
    }

    public function savePolicy(Request $request, ?RegistrationPolicy $policy = null): JsonResponse
    {
        Gate::authorize('registration.configure');
        $creating = ! $policy?->exists;
        $data = $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'programme_id' => ['nullable', 'string', 'exists:programmes,uuid'], 'level' => ['nullable', 'integer', 'between:100,900'],
            'min_units' => ['nullable', 'integer', 'min:0', 'max:60'], 'max_units' => ['nullable', 'integer', 'min:1', 'max:60', 'gte:min_units'],
            'fee_requirement' => ['sometimes', Rule::in(RegistrationPolicy::FEE_REQUIREMENTS)],
            'prerequisite_basis' => ['sometimes', Rule::in(RegistrationPolicy::PREREQUISITE_BASES)],
            'require_curriculum' => ['sometimes', 'boolean'], 'include_outstanding' => ['sometimes', 'boolean'], 'active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('programme_id', $data)) {
            $data['programme_id'] = $data['programme_id'] ? Programme::where('uuid', $data['programme_id'])->value('id') : null;
        }
        $policy ??= new RegistrationPolicy;
        $policy->fill($data);
        $clash = RegistrationPolicy::where('active', true)->where('id', '!=', $policy->id ?? 0)
            ->where(fn ($q) => $policy->programme_id ? $q->where('programme_id', $policy->programme_id) : $q->whereNull('programme_id'))
            ->where(fn ($q) => $policy->level ? $q->where('level', $policy->level) : $q->whereNull('level'))->exists();
        if ($policy->active !== false && $clash) {
            throw ValidationException::withMessages(['programme_id' => 'An active policy already covers this programme and level.']);
        }
        $policy->save();

        return response()->json(['data' => $this->policy($policy->load('programme'))], $creating ? 201 : 200);
    }

    private function policy(RegistrationPolicy $p): array
    {
        return $p->only(['id', 'name', 'level', 'min_units', 'max_units', 'fee_requirement', 'require_curriculum', 'include_outstanding', 'prerequisite_basis', 'active'])
            + ['programme' => $p->programme ? ['id' => $p->programme->uuid, 'code' => $p->programme->code] : null];
    }
}
