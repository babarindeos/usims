<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Http\Resources\TransactionResource;
use App\Modules\Finance\Models\PaymentTransaction;
use App\Modules\Finance\Models\ReconciliationRun;
use App\Modules\Finance\Models\Refund;
use App\Modules\Finance\Services\FinanceReportService;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Finance\Services\ReconciliationService;
use App\Modules\Finance\Services\RefundService;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Programmes\Models\Programme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Bursary's payment workspace: transactions, bank verification, requery, refunds, reconciliation, dashboard. */
class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments, private AccessService $access) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('payments.view');
        $term = trim((string) $request->query('q'));
        $query = PaymentTransaction::with(['invoice', 'person', 'receipt', 'verifier'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('gateway'), fn ($q, $g) => $q->where('gateway', $g))
            ->when($request->query('reconciliation'), fn ($q, $r) => $q->where('reconciliation_status', $r))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('reference', strtoupper($term))->orWhere('gateway_reference', $term)
                ->orWhereHas('invoice', fn ($i) => $i->where('invoice_no', strtoupper($term)))
                ->orWhereHas('person', fn ($p) => $p->whereRaw("lower(surname || ' ' || first_name) like ?", ['%'.mb_strtolower($term).'%']))));
        if (! $this->access->allowsGlobally($request->user(), 'payments.view')) {
            $programmes = $this->access->restrictToOrgUnits($request->user(), 'payments.view', Programme::query()->select('programmes.id'), 'org_unit_id');
            $query->whereHas('invoice.student', fn ($s) => $s->whereIn('programme_id', $programmes));
        }

        return TransactionResource::collection($query->orderByDesc('id')->paginate(min((int) $request->query('per_page', 50), 200)));
    }

    public function show(PaymentTransaction $payment): TransactionResource
    {
        Gate::authorize('payments.view', $payment);

        return new TransactionResource($payment->load(['invoice', 'person', 'receipt', 'verifier', 'events', 'refunds']));
    }

    /** Requery: asks the gateway again. Used when a webhook never arrived. */
    public function verify(PaymentTransaction $payment): TransactionResource
    {
        Gate::authorize('payments.verify', $payment);

        return $this->show($this->payments->verify($payment, 'requery'));
    }

    public function review(Request $request, PaymentTransaction $payment): TransactionResource
    {
        Gate::authorize('payments.verify', $payment);
        $data = $request->validate(['approve' => ['required', 'boolean'], 'remarks' => ['nullable', 'string', 'max:1000']]);
        $this->payments->reviewBank($payment, $data['approve'], $data['remarks'] ?? null, $request->user());

        return $this->show($payment->refresh());
    }

    /** Evidence uploaded with a bank payment. Payers see their own; staff need payments.view. */
    public function evidence(Request $request, PaymentTransaction $payment): StreamedResponse
    {
        $own = $payment->person_id === $request->user()->person_id;
        abort_unless($own || $request->user()->can('payments.view', $payment), 404);
        abort_unless(isset($payment->evidence['path']), 404);
        if (! $own) {
            DB::table('access_logs')->insert([
                'user_id' => $request->user()->id, 'resource_type' => $payment->getMorphClass(), 'resource_id' => $payment->id,
                'purpose' => 'payment_evidence', 'ip_address' => $request->ip(), 'created_at' => now(),
            ]);
        }

        return Storage::disk('local')->response($payment->evidence['path'], $payment->evidence['name'] ?? 'evidence');
    }

    public function requestRefund(Request $request, PaymentTransaction $payment, RefundService $refunds): TransactionResource
    {
        Gate::authorize('refunds.request', $payment);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01'], 'reason' => ['required', 'string', 'max:2000']]);
        $refunds->request($payment, (float) $data['amount'], $data['reason'], $request->user());

        return $this->show($payment->refresh());
    }

    public function refunds(Request $request): JsonResponse
    {
        Gate::authorize('payments.view');
        $rows = Refund::with(['transaction.person', 'transaction.invoice', 'requester'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))->orderByDesc('id')->limit(500)->get();

        return response()->json(['data' => $rows->map(fn ($r) => [
            'id' => $r->uuid, 'amount' => (float) $r->amount, 'reason' => $r->reason, 'status' => $r->status, 'requested_by' => $r->requester?->name,
            'created_at' => $r->created_at->toIso8601String(), 'approved_at' => $r->approved_at?->toIso8601String(),
            'processed_at' => $r->processed_at?->toIso8601String(), 'processed_reference' => $r->processed_reference,
            'payment' => ['id' => $r->transaction->uuid, 'reference' => $r->transaction->reference, 'gateway' => $r->transaction->gateway, 'amount' => (float) $r->transaction->amount_received],
            'payer' => $r->transaction->person->fullName(), 'invoice_no' => $r->transaction->invoice->invoice_no,
        ])]);
    }

    public function processRefund(Request $request, Refund $refund, RefundService $refunds): JsonResponse
    {
        Gate::authorize('refunds.process', $refund);
        $data = $request->validate(['reference' => ['required', 'string', 'max:100']]);
        $refund = $refunds->process($refund, $data['reference'], $request->user());

        return response()->json(['data' => ['id' => $refund->uuid, 'status' => $refund->status]]);
    }

    public function reconciliationRuns(): JsonResponse
    {
        Gate::authorize('reconciliation.manage');

        return response()->json(['data' => ReconciliationRun::with('uploader')->orderByDesc('id')->limit(100)->get()->map(fn ($r) => [
            'id' => $r->uuid, 'gateway' => $r->gateway, 'file_name' => $r->file_name, 'uploaded_by' => $r->uploader?->name, 'created_at' => $r->created_at->toIso8601String(),
            'rows_total' => $r->rows_total, 'matched' => $r->matched, 'discrepancies' => $r->discrepancies,
        ])]);
    }

    public function reconcile(Request $request, ReconciliationService $reconciliation): JsonResponse
    {
        Gate::authorize('reconciliation.manage');
        $data = $request->validate(['gateway' => ['required', Rule::in(['paystack', 'remita', 'bank'])], 'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240']]);
        $run = $reconciliation->import($data['gateway'], $request->file('file'), $request->user());

        return $this->reconciliationRun($run)->setStatusCode(201);
    }

    public function reconciliationRun(ReconciliationRun $run): JsonResponse
    {
        Gate::authorize('reconciliation.manage');
        $run->load(['lines.transaction', 'uploader']);

        return response()->json(['data' => [
            'id' => $run->uuid, 'gateway' => $run->gateway, 'file_name' => $run->file_name, 'uploaded_by' => $run->uploader?->name,
            'created_at' => $run->created_at->toIso8601String(), 'rows_total' => $run->rows_total, 'matched' => $run->matched, 'discrepancies' => $run->discrepancies,
            'lines' => $run->lines->map(fn ($l) => [
                'reference' => $l->gateway_reference, 'amount' => (float) $l->amount, 'paid_on' => $l->paid_on?->toDateString(), 'outcome' => $l->outcome, 'detail' => $l->detail,
                'payment' => $l->transaction ? ['id' => $l->transaction->uuid, 'reference' => $l->transaction->reference] : null,
            ]),
        ]]);
    }

    public function dashboard(Request $request, FinanceReportService $reports): JsonResponse
    {
        Gate::authorize('finance.reports');

        return response()->json(['data' => $reports->dashboard($request->integer('session') ?: null)]);
    }
}
