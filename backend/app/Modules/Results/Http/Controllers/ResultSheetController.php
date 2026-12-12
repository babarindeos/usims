<?php

namespace App\Modules\Results\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Offerings\Models\CourseOfferingStaff;
use App\Modules\Results\Models\ResultEntry;
use App\Modules\Results\Models\ResultSheet;
use App\Modules\Results\Services\GradeCalculator;
use App\Modules\Results\Services\ResultService;
use App\Modules\Staff\Models\Staff;
use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Score entry by the course's lecturers, and the results office's view of sheets (PRD 13.2, 13.3). */
class ResultSheetController extends Controller
{
    public function __construct(private ResultService $results, private AccessService $access) {}

    /** The signed-in lecturer's active teaching assignments with their result sheet state. */
    public function teaching(Request $request): JsonResponse
    {
        Gate::authorize('results.enter');
        $staffIds = Staff::where('person_id', $request->user()->person_id ?? 0)->pluck('id');
        $assignments = CourseOfferingStaff::with(['offering.course', 'offering.semester.session'])->whereIn('staff_id', $staffIds)->where('status', 'active')
            ->whereHas('offering', fn ($q) => $q->where('status', 'published'))->orderByDesc('id')->get();
        $sheets = ResultSheet::whereIn('course_offering_id', $assignments->pluck('course_offering_id'))->get()->keyBy('course_offering_id');

        return response()->json(['data' => $assignments->map(fn ($a) => [
            'offering_id' => $a->offering->uuid, 'code' => $a->offering->course->code, 'title' => $a->offering->course->title, 'group' => $a->offering->group_code,
            'units' => $a->offering->course->credit_units, 'role' => $a->role, 'session' => $a->offering->semester->session->name, 'semester' => $a->offering->semester->name,
            'can_enter' => $this->results->teaches($request->user(), $a->offering),
            'sheet' => ($s = $sheets[$a->course_offering_id] ?? null) ? ['id' => $s->uuid, 'status' => $s->status] : null,
        ])->values()]);
    }

    /** A lecturer opens (and so creates) the sheet; others need results.view and see only an existing sheet. */
    public function forOffering(Request $request, CourseOffering $offering): JsonResponse
    {
        if ($this->results->teaches($request->user(), $offering) && $request->user()->can('results.enter')) {
            $sheet = $this->results->sheetFor($offering);
        } else {
            Gate::authorize('results.view', $offering);
            $sheet = ResultSheet::where('course_offering_id', $offering->id)->firstOrFail();
        }

        return $this->present($request, $sheet);
    }

    public function save(Request $request, CourseOffering $offering): JsonResponse
    {
        $this->mustTeach($request, $offering);
        $data = $request->validate([
            'rows' => ['required', 'array', 'max:2000'], 'rows.*.student_id' => ['required', 'string'],
            'rows.*.scores' => ['nullable', 'array'], 'rows.*.remark' => ['nullable', Rule::in(GradeCalculator::REMARKS)],
        ]);
        $sheet = $this->results->saveScores($this->results->sheetFor($offering), $data['rows'], $request->user());

        return $this->present($request, $sheet);
    }

    public function submit(Request $request, CourseOffering $offering): JsonResponse
    {
        $this->mustTeach($request, $offering);
        $sheet = $this->results->submit($this->results->sheetFor($offering), $request->user());

        return $this->present($request, $sheet);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('results.view');
        $query = ResultSheet::with(['offering.course', 'offering.semester.session', 'offering.orgUnit'])->withCount('entries')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('semester'), fn ($q, $s) => $q->whereHas('offering', fn ($o) => $o->where('semester_id', (int) $s)))
            ->when(trim((string) $request->query('q')), fn ($q, $t) => $q->whereHas('offering.course', fn ($c) => $c->where('code', 'ilike', "%{$t}%")->orWhere('title', 'ilike', "%{$t}%")));
        if (! $this->access->allowsGlobally($request->user(), 'results.view')) {
            $offerings = $this->access->restrictToOrgUnits($request->user(), 'results.view', CourseOffering::query()->select('course_offerings.id'), 'org_unit_id');
            $query->whereIn('course_offering_id', $offerings);
        }
        $page = $query->orderByDesc('id')->paginate(min((int) $request->query('per_page', 50), 200));

        return response()->json([
            'data' => collect($page->items())->map(fn (ResultSheet $s) => [
                'id' => $s->uuid, 'status' => $s->status, 'students' => $s->entries_count, 'offering_id' => $s->offering->uuid,
                'code' => $s->offering->course->code, 'title' => $s->offering->course->title, 'group' => $s->offering->group_code, 'department' => $s->offering->orgUnit?->name,
                'session' => $s->offering->semester->session->name, 'semester' => $s->offering->semester->name,
                'submitted_at' => $s->submitted_at?->toIso8601String(), 'approved_at' => $s->approved_at?->toIso8601String(), 'published_at' => $s->published_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, ResultSheet $sheet): JsonResponse
    {
        Gate::authorize('results.view', $sheet);

        return $this->present($request, $sheet);
    }

    /** Releases approved sheets to students; each must be within the publisher's scope. */
    public function publish(Request $request): JsonResponse
    {
        Gate::authorize('results.publish');
        $data = $request->validate(['sheets' => ['required', 'array', 'min:1', 'max:500'], 'sheets.*' => ['string', 'exists:result_sheets,uuid']]);
        $sheets = ResultSheet::with('offering.course')->whereIn('uuid', $data['sheets'])->get();
        $sheets->each(fn ($s) => Gate::authorize('results.publish', $s));

        return response()->json(['data' => ['published' => $this->results->publish($sheets, $request->user())]]);
    }

    private function mustTeach(Request $request, CourseOffering $offering): void
    {
        Gate::authorize('results.enter');
        abort_unless($this->results->teaches($request->user(), $offering), 403, 'Only staff assigned to teach or examine this course can enter its results.');
    }

    private function present(Request $request, ResultSheet $sheet): JsonResponse
    {
        $sheet->load(['offering.course', 'offering.semester.session', 'offering.orgUnit', 'scale.bands', 'scheme.components', 'entries.student.person', 'submitter']);
        $workflow = WorkflowInstance::where('subject_type', $sheet->getMorphClass())->where('subject_id', $sheet->id)->with(['currentStage', 'actions.user', 'actions.stage'])->latest('id')->first();
        $user = $request->user();
        $teaches = $this->results->teaches($user, $sheet->offering) && $user->can('results.enter');
        $entries = $sheet->entries->sortBy(fn (ResultEntry $e) => $e->student->matric_no)->values();

        return response()->json(['data' => [
            'id' => $sheet->uuid, 'status' => $sheet->status,
            'offering' => ['id' => $sheet->offering->uuid, 'code' => $sheet->offering->course->code, 'title' => $sheet->offering->course->title, 'units' => $sheet->offering->course->credit_units,
                'group' => $sheet->offering->group_code, 'department' => $sheet->offering->orgUnit?->name, 'session' => $sheet->offering->semester->session->name, 'semester' => $sheet->offering->semester->name],
            'scheme' => ['name' => $sheet->scheme->name, 'components' => $sheet->scheme->components->map(fn ($c) => ['code' => $c->code, 'name' => $c->name, 'max' => $c->max_score])->values()],
            'scale' => ['name' => $sheet->scale->name, 'bands' => $sheet->scale->bands->map(fn ($b) => $b->only(['grade', 'min_score', 'max_score', 'point', 'passed']))->values()],
            'entries' => $entries->map(fn (ResultEntry $e) => [
                'student_id' => $e->student->uuid, 'matric_no' => $e->student->matric_no, 'name' => $e->student->person->fullName(),
                'scores' => $e->scores ?? (object) [], 'remark' => $e->remark, 'total' => $e->total, 'grade' => $e->grade, 'point' => $e->point, 'passed' => $e->passed,
            ]),
            'distribution' => $entries->whereNotNull('grade')->countBy('grade'),
            'submitted' => $sheet->submitted_at ? ['by' => $sheet->submitter?->name, 'at' => $sheet->submitted_at->toIso8601String()] : null,
            'approved_at' => $sheet->approved_at?->toIso8601String(), 'published_at' => $sheet->published_at?->toIso8601String(),
            'workflow' => $workflow ? ['id' => $workflow->uuid, 'reference' => $workflow->reference, 'status' => $workflow->status, 'current_stage' => $workflow->currentStage?->name,
                'actions' => $workflow->actions->map(fn ($a) => ['action' => $a->action, 'stage' => $a->stage?->name, 'by' => $a->user?->name, 'remarks' => $a->remarks, 'at' => $a->created_at->toIso8601String()])->values()] : null,
            'can' => ['enter' => $teaches && $sheet->isEditable(), 'publish' => $sheet->status === 'approved' && $user->can('results.publish', $sheet)],
        ]]);
    }
}
