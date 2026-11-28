<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Http\Resources\InvoiceResource;
use App\Modules\Finance\Models\FeeAdjustment;
use App\Modules\Finance\Models\FeeSchedule;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Services\AdjustmentService;
use App\Modules\Finance\Services\FeeAssessment;
use App\Modules\Finance\Services\InvoiceService;
use App\Modules\Finance\Services\LedgerService;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Programmes\Models\Programme;
use App\Modules\Registry\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Bursary's view of invoices: search, bulk generation for a cohort, cancellation and adjustments. */
class InvoiceController extends Controller
{
    public const DETAIL = ['person', 'student.programme', 'session', 'lines.item.category', 'transactions.receipt', 'transactions.verifier', 'adjustments.requester'];

    public function __construct(private InvoiceService $invoices, private AccessService $access) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('invoices.view');
        $term = trim((string) $request->query('q'));
        $query = Invoice::with(['person', 'student.programme', 'session'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('purpose'), fn ($q, $p) => $q->where('purpose', $p))
            ->when($request->query('session'), fn ($q, $s) => $q->where('academic_session_id', (int) $s))
            ->when($request->query('schedule'), fn ($q, $s) => $q->whereHas('schedule', fn ($w) => $w->where('uuid', $s)))
            ->when($request->query('adjustment'), fn ($q, $a) => $q->whereHas('adjustments', fn ($w) => $w->where('uuid', $a)))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('invoice_no', strtoupper($term))
                ->orWhereHas('student', fn ($s) => $s->where('matric_no', strtoupper($term)))
                ->orWhereHas('person', fn ($p) => $p->whereRaw("lower(surname || ' ' || first_name) like ?", ['%'.mb_strtolower($term).'%']))));
        if (! $this->access->allowsGlobally($request->user(), 'invoices.view')) {
            $programmes = $this->access->restrictToOrgUnits($request->user(), 'invoices.view', Programme::query()->select('programmes.id'), 'org_unit_id');
            $query->whereHas('student', fn ($s) => $s->whereIn('programme_id', $programmes));
        }

        return InvoiceResource::collection($query->orderByDesc('id')->paginate(min((int) $request->query('per_page', 50), 200)));
    }

    public function show(Request $request, Invoice $invoice, LedgerService $ledger): InvoiceResource
    {
        Gate::authorize('invoices.view', $invoice);

        return (new InvoiceResource($invoice->load(self::DETAIL)))->withExtra([
            'minimum_payment' => $invoice->isOpen() ? $this->invoices->minimumPayment($invoice) : 0,
        ]);
    }

    /** Invoices every eligible student matching the filters who has none for this schedule yet (mandatory fees only). */
    public function generate(Request $request, FeeAssessment $assessment): JsonResponse
    {
        Gate::authorize('invoices.manage');
        $data = $request->validate([
            'schedule_id' => ['required', 'string', 'exists:fee_schedules,uuid'],
            'programme_id' => ['nullable', 'string', 'exists:programmes,uuid'], 'level' => ['nullable', 'integer', 'between:100,900'],
        ]);
        $schedule = FeeSchedule::where('uuid', $data['schedule_id'])->firstOrFail();
        if ($schedule->status !== 'approved') {
            throw ValidationException::withMessages(['schedule_id' => 'Only an approved schedule can be invoiced.']);
        }
        $programmes = $this->access->restrictToOrgUnits($request->user(), 'invoices.manage', Programme::query()->select('programmes.id'), 'org_unit_id');
        $students = Student::whereIn('status', ['matriculated', 'active'])->whereIn('programme_id', $programmes)
            ->when($data['programme_id'] ?? null, fn ($q, $p) => $q->whereHas('programme', fn ($w) => $w->where('uuid', $p)))
            ->when($data['level'] ?? null, fn ($q, $l) => $q->where('current_level', $l))
            ->whereNotExists(fn ($q) => $q->from('invoices')->whereColumn('invoices.student_id', 'students.id')->where('fee_schedule_id', $schedule->id)->where('status', '!=', 'cancelled'))
            ->limit(2000)->get();
        $issued = 0;
        $skipped = [];
        foreach ($students as $student) {
            try {
                $this->invoices->issueForStudent($student, $schedule, [], $request->user());
                $issued++;
            } catch (ValidationException $e) {
                $skipped[] = ['matric_no' => $student->matric_no, 'reason' => collect($e->errors())->flatten()->first()];
            }
        }

        return response()->json(['data' => ['issued' => $issued, 'skipped' => $skipped]]);
    }

    public function cancel(Request $request, Invoice $invoice): InvoiceResource
    {
        Gate::authorize('invoices.manage', $invoice);
        $this->invoices->cancel($invoice, $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'], $request->user());

        return new InvoiceResource($invoice->refresh()->load(self::DETAIL));
    }

    public function requestAdjustment(Request $request, Invoice $invoice, AdjustmentService $adjustments): InvoiceResource
    {
        Gate::authorize('invoices.manage', $invoice);
        $data = $request->validate([
            'kind' => ['required', Rule::in(FeeAdjustment::KINDS)], 'amount' => ['required', 'numeric', 'min:0.01'],
            'sponsor' => ['nullable', 'string', 'max:255'], 'reason' => ['required', 'string', 'max:2000'],
        ]);
        $adjustments->request($invoice, $data, $request->user());

        return new InvoiceResource($invoice->refresh()->load(self::DETAIL));
    }

    /** A student's account: every invoice and the ledger with running balance. */
    public function statement(Student $student, LedgerService $ledger): JsonResponse
    {
        Gate::authorize('invoices.view', $student);

        return response()->json(['data' => [
            'student' => ['id' => $student->uuid, 'matric_no' => $student->matric_no, 'name' => $student->person->fullName()],
            'entries' => $ledger->statement($student->person_id),
        ]]);
    }
}
