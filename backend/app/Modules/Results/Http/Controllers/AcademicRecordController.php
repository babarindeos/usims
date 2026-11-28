<?php

namespace App\Modules\Results\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Registry\Models\Student;
use App\Modules\Results\Models\ResultAmendment;
use App\Modules\Results\Models\StudentResult;
use App\Modules\Results\Services\AcademicRecord;
use App\Modules\Results\Services\GradeCalculator;
use App\Modules\Results\Services\ResultService;
use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The academic record: the student's published results, staff views, and amendments (PRD 13.4, 13.5). */
class AcademicRecordController extends Controller
{
    public function __construct(private AcademicRecord $record, private ResultService $results, private AccessService $access) {}

    /** The student sees approved and published results only. */
    public function mine(Request $request): JsonResponse
    {
        Gate::authorize('results.own');
        $student = Student::with(['programme', 'person'])->where('person_id', $request->user()->person_id)->latest('id')->first()
            ?? throw ValidationException::withMessages(['student' => 'No student record is linked to this account.']);

        return response()->json(['data' => $this->header($student) + $this->record->summary($student, true)]);
    }

    /** Staff see every approved result, including those not yet published, with versions for amendment. */
    public function student(Student $student): JsonResponse
    {
        Gate::authorize('results.view', $student);
        $summary = $this->record->summary($student, false);
        $amendments = ResultAmendment::with('result.course')->whereHas('result', fn ($q) => $q->where('student_id', $student->id))->orderByDesc('id')->get();

        return response()->json(['data' => $this->header($student) + $summary + [
            'amendments' => $amendments->map(fn ($a) => $this->amendment($a))->values(),
            // The assessment components each current result was scored on, so an amendment can be entered against them.
            'components' => StudentResult::with('sheet.scheme.components')->current()->where('student_id', $student->id)->get()
                ->mapWithKeys(fn ($r) => [$r->uuid => $r->sheet?->scheme?->components->map(fn ($c) => ['code' => $c->code, 'name' => $c->name, 'max' => $c->max_score])->values() ?? []]),
            'history' => StudentResult::with('course')->where('student_id', $student->id)->whereNotNull('superseded_at')->orderByDesc('id')->get()
                ->map(fn ($r) => ['code' => $r->course->code, 'version' => $r->version, 'total' => $r->total, 'grade' => $r->grade, 'superseded_at' => $r->superseded_at->toIso8601String()])->values(),
        ]]);
    }

    public function requestAmendment(Request $request, StudentResult $result): JsonResponse
    {
        Gate::authorize('results.amend', $result->offering);
        $data = $request->validate([
            'scores' => ['nullable', 'array'], 'remark' => ['nullable', Rule::in(GradeCalculator::REMARKS)],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $amendment = $this->results->requestAmendment($result, $data['scores'] ?? null, $data['remark'] ?? null, $data['reason'], $request->user());

        return response()->json(['data' => $this->amendment($amendment->load('result.course'))], 201);
    }

    public function amendments(Request $request): JsonResponse
    {
        Gate::authorize('results.view');
        $query = ResultAmendment::with(['result.course', 'result.student.person', 'requester'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('id'), fn ($q, $id) => $q->where('uuid', $id));
        if (! $this->access->allowsGlobally($request->user(), 'results.view')) {
            $offerings = $this->access->restrictToOrgUnits($request->user(), 'results.view', CourseOffering::query()->select('course_offerings.id'), 'org_unit_id');
            $query->whereHas('result', fn ($r) => $r->whereIn('course_offering_id', $offerings));
        }
        $page = $query->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn ($a) => $this->amendment($a) + [
                'student' => ['id' => $a->result->student->uuid, 'matric_no' => $a->result->student->matric_no, 'name' => $a->result->student->person->fullName()],
                'requested_by' => $a->requester?->name,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    private function amendment(ResultAmendment $a): array
    {
        $workflow = WorkflowInstance::where('subject_type', $a->getMorphClass())->where('subject_id', $a->id)->latest('id')->first();

        return [
            'id' => $a->uuid, 'status' => $a->status, 'reason' => $a->reason, 'course' => $a->result->course->code,
            'from' => ['scores' => $a->result->scores, 'total' => $a->result->total, 'grade' => $a->result->grade, 'remark' => $a->result->remark],
            'to' => ['scores' => $a->scores, 'remark' => $a->remark],
            'requested_at' => $a->created_at->toIso8601String(), 'applied_at' => $a->applied_at?->toIso8601String(),
            'workflow' => $workflow ? ['id' => $workflow->uuid, 'reference' => $workflow->reference, 'status' => $workflow->status] : null,
        ];
    }

    private function header(Student $student): array
    {
        $student->loadMissing(['programme', 'person']);

        return ['student' => ['id' => $student->uuid, 'matric_no' => $student->matric_no, 'name' => $student->person->fullName(), 'programme' => $student->programme->name, 'level' => $student->current_level, 'status' => $student->status]];
    }
}
