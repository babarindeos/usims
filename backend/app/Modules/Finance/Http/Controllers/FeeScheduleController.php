<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Http\Resources\FeeScheduleResource;
use App\Modules\Finance\Models\FeeItem;
use App\Modules\Finance\Models\FeeSchedule;
use App\Modules\Finance\Models\FeeScheduleLine;
use App\Modules\Finance\Services\FeeAssessment;
use App\Modules\Finance\Services\FeeScheduleService;
use App\Modules\Registry\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Fee schedules per session (PRD 10.2, 10.3). Drafted by Bursary, approved through the workflow engine. */
class FeeScheduleController extends Controller
{
    public function __construct(private FeeScheduleService $schedules) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('fees.view');

        return FeeScheduleResource::collection(FeeSchedule::with(['session', 'basedOn'])->withCount('lines')
            ->when($request->query('session'), fn ($q, $s) => $q->where('academic_session_id', (int) $s))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('academic_session_id')->orderBy('name')->orderByDesc('version')->get());
    }

    public function show(FeeSchedule $schedule): FeeScheduleResource
    {
        Gate::authorize('fees.view');

        return new FeeScheduleResource($schedule->load(['session', 'basedOn', 'lines.item.category']));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('fees.configure');
        $data = $this->validated($request, true);
        $this->schedules->checkInstallments($data['installments'] ?? null);
        $schedule = $this->schedules->create($data, $request->user());

        return (new FeeScheduleResource($schedule->load(['session', 'lines'])))->response()->setStatusCode(201);
    }

    public function update(Request $request, FeeSchedule $schedule): FeeScheduleResource
    {
        Gate::authorize('fees.configure');
        $this->schedules->update($schedule, $this->validated($request, false));

        return $this->show($schedule->refresh());
    }

    public function addLine(Request $request, FeeSchedule $schedule): FeeScheduleResource
    {
        Gate::authorize('fees.configure');
        $data = $this->lineData($request, true);
        $this->schedules->addLine($schedule, $data);

        return $this->show($schedule);
    }

    public function updateLine(Request $request, FeeSchedule $schedule, int $line): FeeScheduleResource
    {
        Gate::authorize('fees.configure');
        $row = FeeScheduleLine::where('fee_schedule_id', $schedule->id)->findOrFail($line);
        $this->schedules->updateLine($row, $this->lineData($request, false));

        return $this->show($schedule);
    }

    public function removeLine(FeeSchedule $schedule, int $line): Response
    {
        Gate::authorize('fees.configure');
        $this->schedules->removeLine(FeeScheduleLine::where('fee_schedule_id', $schedule->id)->findOrFail($line));

        return response()->noContent();
    }

    public function submit(Request $request, FeeSchedule $schedule): FeeScheduleResource
    {
        Gate::authorize('fees.configure');
        $this->schedules->submit($schedule, $request->user(), $request->validate(['remarks' => ['nullable', 'string', 'max:2000']])['remarks'] ?? null);

        return $this->show($schedule->refresh());
    }

    public function newVersion(Request $request, FeeSchedule $schedule): JsonResponse
    {
        Gate::authorize('fees.configure');
        $copy = $this->schedules->newVersion($schedule->load('lines'), $request->user());

        return $this->show($copy)->response()->setStatusCode(201);
    }

    public function retire(Request $request, FeeSchedule $schedule): FeeScheduleResource
    {
        Gate::authorize('fees.approve');
        $this->schedules->retire($schedule, $request->validate(['reason' => ['required', 'string', 'max:500']])['reason']);

        return $this->show($schedule);
    }

    /** What one student would be charged, for checking a schedule before or after approval. */
    public function preview(Request $request, FeeSchedule $schedule, FeeAssessment $assessment): JsonResponse
    {
        Gate::authorize('fees.view');
        $term = strtoupper(trim((string) $request->query('student')));
        $student = Student::where('matric_no', $term)->orWhere('student_no', $term)->first()
            ?? throw ValidationException::withMessages(['student' => 'No student with that matric or student number.']);
        $lines = $assessment->applicable($schedule, $student);

        return response()->json(['data' => [
            'student' => ['matric_no' => $student->matric_no, 'name' => $student->person->fullName()],
            'facts' => $assessment->facts($student, $schedule),
            'lines' => $lines->map(fn ($l) => ['id' => $l->id, 'item' => $l->item->name, 'amount' => (float) $l->amount, 'mandatory' => $l->mandatory])->values(),
            'mandatory_total' => (float) $lines->where('mandatory', true)->sum('amount'),
        ]]);
    }

    private function validated(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';
        $data = $request->validate([
            'academic_session_id' => [$creating ? 'required' : 'prohibited', 'integer', 'exists:academic_sessions,id'],
            'name' => [$req, 'string', 'max:255'],
            'due_on' => ['nullable', 'date'], 'late_fee_amount' => ['sometimes', 'numeric', 'min:0', 'max:100000000'],
            'late_fee_after' => ['nullable', 'date'], 'notes' => ['nullable', 'string', 'max:5000'],
            'installments' => ['nullable', 'array', 'max:6'], 'installments.*.label' => ['required', 'string', 'max:60'],
            'installments.*.percent' => ['required', 'numeric', 'min:1', 'max:100'],
        ]);
        if ($creating && FeeSchedule::where('academic_session_id', $data['academic_session_id'])->where('name', $data['name'])->exists()) {
            throw ValidationException::withMessages(['name' => 'A schedule with this name already exists for the session. Create a new version of it instead.']);
        }

        return $data;
    }

    private function lineData(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';
        $data = $request->validate([
            'fee_item' => [$req, 'string', Rule::exists('fee_items', 'code')->where('active', true)],
            'amount' => [$req, 'numeric', 'min:0.01', 'max:100000000'], 'mandatory' => ['sometimes', 'boolean'],
            'conditions' => ['sometimes', 'nullable', 'array'],
            'conditions.programmes' => ['nullable', 'array'], 'conditions.programmes.*' => ['string', 'exists:programmes,code'],
            'conditions.org_units' => ['nullable', 'array'], 'conditions.org_units.*' => ['string', 'exists:org_units,uuid'],
            'conditions.levels' => ['nullable', 'array'], 'conditions.levels.*' => ['integer', 'between:100,900'],
            'conditions.admission_categories' => ['nullable', 'array'], 'conditions.admission_categories.*' => ['string', 'exists:admission_categories,code'],
            'conditions.study_modes' => ['nullable', 'array'], 'conditions.study_modes.*' => ['string', 'exists:study_modes,code'],
            'conditions.residency' => ['nullable', Rule::in(['domestic', 'international'])],
            'conditions.entry' => ['nullable', Rule::in(['new', 'returning'])],
        ]);
        if (isset($data['fee_item'])) {
            $data['fee_item_id'] = FeeItem::where('code', $data['fee_item'])->value('id');
            unset($data['fee_item']);
        }
        if (array_key_exists('conditions', $data)) {
            $data['conditions'] = array_filter($data['conditions'] ?? [], fn ($v) => $v !== null && $v !== [] && $v !== '') ?: null;
        }

        return $data;
    }
}
