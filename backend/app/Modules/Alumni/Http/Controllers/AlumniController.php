<?php

namespace App\Modules\Alumni\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Alumni\Models\AlumniEngagement;
use App\Modules\Alumni\Models\Alumnus;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Programmes\Models\Programme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Alumni directory, the graduate's own profile and engagement records (PRD 14.4). */
class AlumniController extends Controller
{
    public function __construct(private AccessService $access) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('alumni.view');
        $query = Alumnus::with(['person', 'programme', 'session', 'faculty'])
            ->when($request->query('session'), fn ($q, $s) => $q->where('graduation_session_id', (int) $s))
            ->when($request->query('programme'), fn ($q, $p) => $q->whereHas('programme', fn ($w) => $w->where('uuid', $p)))
            ->when($request->boolean('members'), fn ($q) => $q->where('association_member', true))
            ->when(trim((string) $request->query('q')), fn ($q, $t) => $q->where(fn ($w) => $w->where('alumni_no', 'ilike', "%{$t}%")->orWhere('employer', 'ilike', "%{$t}%")
                ->orWhereHas('person', fn ($p) => $p->where('surname', 'ilike', "%{$t}%")->orWhere('first_name', 'ilike', "%{$t}%"))));
        if (! $this->access->allowsGlobally($request->user(), 'alumni.view')) {
            $query->whereIn('programme_id', $this->access->restrictToOrgUnits($request->user(), 'alumni.view', Programme::query()->select('id'), 'org_unit_id'));
        }
        $page = $query->orderByDesc('id')->paginate(min((int) $request->query('per_page', 50), 200));

        return response()->json(['data' => collect($page->items())->map(fn ($a) => $this->row($a)), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    public function show(Alumnus $alumnus): JsonResponse
    {
        Gate::authorize('alumni.view', $alumnus);

        return response()->json(['data' => $this->full($alumnus)]);
    }

    public function update(Request $request, Alumnus $alumnus): JsonResponse
    {
        Gate::authorize('alumni.manage', $alumnus);
        $alumnus->update($this->validated($request) + $request->validate(['association_joined_on' => ['nullable', 'date']]));

        return response()->json(['data' => $this->full($alumnus)]);
    }

    public function mine(Request $request): JsonResponse
    {
        Gate::authorize('alumni.own');

        return response()->json(['data' => $this->full($this->own($request))]);
    }

    public function updateMine(Request $request): JsonResponse
    {
        Gate::authorize('alumni.own');
        $alumnus = $this->own($request);
        $data = $this->validated($request);
        if (($data['association_member'] ?? false) && ! $alumnus->association_member) {
            $data['association_joined_on'] = now()->toDateString();
        }
        $alumnus->update($data);
        if (isset($data['employer']) || isset($data['occupation'])) {
            $alumnus->engagements()->create(['kind' => 'career_update', 'title' => trim(($data['occupation'] ?? $alumnus->occupation).' at '.($data['employer'] ?? $alumnus->employer), ' at'), 'occurred_on' => now()->toDateString(), 'recorded_by' => $request->user()->id]);
        }

        return response()->json(['data' => $this->full($alumnus)]);
    }

    public function engage(Request $request, Alumnus $alumnus): JsonResponse
    {
        Gate::authorize('alumni.manage', $alumnus);
        $data = $request->validate(['kind' => ['required', Rule::in(AlumniEngagement::KINDS)], 'title' => ['required', 'string', 'max:255'], 'occurred_on' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $alumnus->engagements()->create($data + ['recorded_by' => $request->user()->id]);

        return response()->json(['data' => $this->full($alumnus)], 201);
    }

    private function own(Request $request): Alumnus
    {
        return Alumnus::where('person_id', $request->user()->person_id ?? 0)->latest('id')->first()
            ?? throw ValidationException::withMessages(['alumnus' => 'No alumni record is linked to this account.']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'], 'address' => ['nullable', 'string', 'max:500'], 'country' => ['nullable', 'string', 'max:80'],
            'employer' => ['nullable', 'string', 'max:255'], 'occupation' => ['nullable', 'string', 'max:255'], 'association_member' => ['sometimes', 'boolean'],
            'association_chapter' => ['nullable', 'string', 'max:120'], 'consents_to_contact' => ['sometimes', 'boolean'],
        ]);
    }

    private function row(Alumnus $a): array
    {
        return [
            'id' => $a->uuid, 'alumni_no' => $a->alumni_no, 'name' => $a->person->fullName(), 'programme' => $a->programme->name, 'faculty' => $a->faculty?->name,
            'session' => $a->session->name, 'award' => $a->award, 'degree_class' => $a->degree_class, 'employer' => $a->employer, 'occupation' => $a->occupation,
            'association_member' => $a->association_member, 'email' => $a->consents_to_contact ? $a->email : null, 'consents_to_contact' => $a->consents_to_contact,
        ];
    }

    private function full(Alumnus $a): array
    {
        $a->load(['person', 'programme', 'session', 'faculty', 'student', 'engagements.recorder']);

        return $this->row($a) + $a->only(['phone', 'address', 'country', 'association_chapter']) + [
            'email' => $a->email, 'association_joined_on' => $a->association_joined_on?->toDateString(), 'student' => ['id' => $a->student->uuid, 'matric_no' => $a->student->matric_no],
            'engagements' => $a->engagements->map(fn ($e) => ['id' => $e->id, 'kind' => $e->kind, 'title' => $e->title, 'occurred_on' => $e->occurred_on->toDateString(), 'notes' => $e->notes, 'by' => $e->recorder?->name])->values(),
        ];
    }
}
