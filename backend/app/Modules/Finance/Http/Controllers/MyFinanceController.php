<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Gateways\GatewayRegistry;
use App\Modules\Finance\Http\Resources\InvoiceResource;
use App\Modules\Finance\Http\Resources\TransactionResource;
use App\Modules\Finance\Models\FeeSchedule;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\PaymentGateway;
use App\Modules\Finance\Models\PaymentTransaction;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Services\FeeAssessment;
use App\Modules\Finance\Services\InvoiceService;
use App\Modules\Finance\Services\LedgerService;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Institution\Models\Setting;
use App\Modules\Registry\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The payer's own fees: students and applicants reach only invoices issued to their person record. */
class MyFinanceController extends Controller
{
    public function __construct(private InvoiceService $invoices, private PaymentService $payments, private GatewayRegistry $gateways) {}

    /** Invoices, schedules the student can request an invoice for, the statement and payment options. */
    public function overview(Request $request, FeeAssessment $assessment, LedgerService $ledger): JsonResponse
    {
        Gate::authorize('fees.pay');
        $person = $request->user()->person_id;
        $student = Student::with(['programme', 'person', 'category'])->where('person_id', $person)->whereIn('status', ['matriculated', 'active'])->latest('id')->first();
        $invoices = Invoice::with(['session', 'student.programme', 'person'])->where('person_id', $person)->orderByDesc('id')->get();
        $requestable = [];
        if ($student) {
            $taken = $invoices->where('status', '!=', 'cancelled')->pluck('fee_schedule_id')->filter()->all();
            foreach (FeeSchedule::with('session')->where('status', 'approved')->whereNotIn('id', $taken)->orderByDesc('academic_session_id')->get() as $schedule) {
                $lines = $assessment->applicable($schedule, $student);
                if ($lines->isNotEmpty()) {
                    $requestable[] = [
                        'id' => $schedule->uuid, 'name' => $schedule->name, 'session' => $schedule->session->name, 'due_on' => $schedule->due_on?->toDateString(),
                        'installments' => $schedule->installments ?? [],
                        'lines' => $lines->map(fn ($l) => ['id' => $l->id, 'item' => $l->item->name, 'category' => $l->item->category?->name, 'amount' => (float) $l->amount, 'mandatory' => $l->mandatory])->values(),
                    ];
                }
            }
        }

        return response()->json(['data' => [
            'student' => $student ? ['matric_no' => $student->matric_no, 'programme' => $student->programme->name, 'level' => $student->current_level] : null,
            'invoices' => InvoiceResource::collection($invoices),
            'requestable' => $requestable,
            'statement' => $ledger->statement($person),
            'gateways' => $this->options(),
            'bank_instructions' => Setting::where('key', 'bank_payment_instructions')->value('value'),
        ]]);
    }

    public function requestInvoice(Request $request): JsonResponse
    {
        Gate::authorize('fees.pay');
        $data = $request->validate(['schedule_id' => ['required', 'string', 'exists:fee_schedules,uuid'], 'optional_lines' => ['array'], 'optional_lines.*' => ['integer']]);
        $student = Student::where('person_id', $request->user()->person_id)->whereIn('status', ['matriculated', 'active'])->latest('id')->first()
            ?? throw ValidationException::withMessages(['student' => 'Only a matriculated student can request fees.']);
        $invoice = $this->invoices->issueForStudent($student, FeeSchedule::where('uuid', $data['schedule_id'])->firstOrFail(), $data['optional_lines'] ?? [], $request->user());

        return $this->present($invoice)->response()->setStatusCode(201);
    }

    public function show(Request $request, Invoice $invoice): InvoiceResource
    {
        $this->own($request, $invoice);

        return $this->present($invoice);
    }

    /** Starts an online payment; the browser goes to the returned URL. Nothing is marked paid here. */
    public function pay(Request $request, Invoice $invoice): JsonResponse
    {
        $this->own($request, $invoice);
        $data = $request->validate(['gateway' => ['required', 'string'], 'amount' => ['nullable', 'numeric', 'min:1']]);
        $callback = rtrim(config('app.frontend_url'), '/').'/payments/return?invoice='.$invoice->uuid;
        $tx = $this->payments->initiate($invoice, $data['gateway'], isset($data['amount']) ? (float) $data['amount'] : null, $request->user(), $callback);

        return response()->json(['data' => ['reference' => $tx->reference, 'authorization_url' => $tx->authorization_url, 'gateway_reference' => $tx->gateway_reference]], 201);
    }

    public function bankPayment(Request $request, Invoice $invoice): InvoiceResource
    {
        $this->own($request, $invoice);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'], 'reference' => ['required', 'string', 'max:60'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'], 'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
        ]);
        $path = $request->file('file')->store("finance/evidence/{$invoice->uuid}", 'local');
        $this->payments->recordBank($invoice, (float) $data['amount'], $data['reference'], $data['paid_on'], [
            'path' => $path, 'name' => mb_substr($request->file('file')->getClientOriginalName(), 0, 255), 'mime' => $request->file('file')->getMimeType(),
        ], $request->user());

        return $this->present($invoice->refresh());
    }

    /** Called when the payer returns from the gateway: verifies server to server, never trusts the redirect. */
    public function confirm(Request $request, string $reference): JsonResponse
    {
        Gate::authorize('fees.pay');
        $tx = PaymentTransaction::where('reference', $reference)->where('person_id', $request->user()->person_id)->firstOrFail();
        if ($tx->status === 'pending' && $this->gateways->isOnline($tx->gateway)) {
            $tx = $this->payments->verify($tx, 'callback');
        }

        return response()->json(['data' => (new TransactionResource($tx->load(['invoice', 'receipt'])))->resolve() + ['invoice_id' => $tx->invoice->uuid]]);
    }

    public function receipt(Request $request, Receipt $receipt): JsonResponse
    {
        $receipt->load(['invoice.lines', 'invoice.student.programme', 'invoice.session', 'transaction', 'invoice.person']);
        abort_unless($receipt->person_id === $request->user()->person_id || $request->user()->can('payments.view', $receipt->transaction), 404);
        $i = $receipt->invoice;

        return response()->json(['data' => [
            'id' => $receipt->uuid, 'receipt_no' => $receipt->receipt_no, 'issued_at' => $receipt->issued_at->toIso8601String(), 'amount' => (float) $receipt->amount,
            'payer' => $i->person->fullName(), 'person_no' => $i->person->person_no, 'matric_no' => $i->student?->matric_no, 'programme' => $i->student?->programme?->name,
            'invoice' => ['invoice_no' => $i->invoice_no, 'description' => $i->description, 'session' => $i->session?->name, 'total' => (float) $i->total, 'balance' => $i->balance()],
            'payment' => ['reference' => $receipt->transaction->reference, 'gateway' => $receipt->transaction->gateway, 'gateway_reference' => $receipt->transaction->gateway_reference, 'paid_at' => ($receipt->transaction->paid_at ?? $receipt->transaction->verified_at)?->toIso8601String()],
            'institution' => Setting::where('key', 'branding')->value('value')['institution_name'] ?? null,
        ]]);
    }

    private function options(): array
    {
        $available = $this->gateways->available();

        return PaymentGateway::whereIn('code', $available)->orderBy('id')->get()->map(fn ($g) => ['code' => $g->code, 'name' => $g->name, 'online' => $this->gateways->isOnline($g->code)])->all();
    }

    private function present(Invoice $invoice): InvoiceResource
    {
        $invoice->load(['person', 'student.programme', 'session', 'lines.item.category', 'transactions.receipt', 'transactions.verifier']);

        return (new InvoiceResource($invoice))->withExtra([
            'minimum_payment' => $invoice->isOpen() ? $this->invoices->minimumPayment($invoice) : 0,
            'gateways' => $this->options(),
            'accepts_bank' => in_array('bank', $this->gateways->available(), true),
        ]);
    }

    private function own(Request $request, Invoice $invoice): void
    {
        Gate::authorize('fees.pay');
        abort_unless($invoice->person_id === $request->user()->person_id, 404);
    }
}
