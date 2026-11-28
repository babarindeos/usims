<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Events\InvoiceSettled;
use App\Modules\Finance\Models\FeeAdjustment;
use App\Modules\Finance\Models\FeeItem;
use App\Modules\Finance\Models\FeeSchedule;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\InvoiceLine;
use App\Modules\Identity\Models\Person;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\IdentifierService;
use App\Modules\Registry\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issues invoices and keeps their totals. Lines are append-only: waivers and late charges are new
 * lines, so an invoice always shows how its amount came about, and never changes when a fee
 * schedule is edited later.
 */
class InvoiceService
{
    public function __construct(private IdentifierService $identifiers, private FeeAssessment $assessment, private LedgerService $ledger) {}

    /** Invoice a student against an approved schedule: every applicable mandatory line plus the optional ones chosen. */
    public function issueForStudent(Student $student, FeeSchedule $schedule, array $optionalLineIds = [], ?User $by = null): Invoice
    {
        if ($schedule->status !== 'approved') {
            throw ValidationException::withMessages(['schedule' => 'Only an approved fee schedule can be invoiced.']);
        }
        if (! in_array($student->status, ['matriculated', 'active'], true)) {
            throw ValidationException::withMessages(['student' => "A {$student->status} student cannot be invoiced."]);
        }
        $lines = $this->assessment->applicable($schedule, $student)
            ->filter(fn ($l) => $l->mandatory || in_array($l->id, $optionalLineIds, true));
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['schedule' => 'No fee in this schedule applies to this student.']);
        }
        $exists = Invoice::where('student_id', $student->id)->where('fee_schedule_id', $schedule->id)->where('status', '!=', 'cancelled')->exists()
            || Invoice::where('student_id', $student->id)->whereNot('status', 'cancelled')
                ->whereHas('schedule', fn ($q) => $q->where('academic_session_id', $schedule->academic_session_id)->where('name', $schedule->name))->exists();
        if ($exists) {
            throw ValidationException::withMessages(['schedule' => 'An invoice for these fees already exists. Cancel it first to issue a new one.']);
        }

        return DB::transaction(function () use ($student, $schedule, $lines, $by) {
            $invoice = $this->create([
                'person_id' => $student->person_id, 'student_id' => $student->id, 'academic_session_id' => $schedule->academic_session_id,
                'fee_schedule_id' => $schedule->id, 'purpose' => 'school_fees', 'description' => "{$schedule->name}, {$schedule->session->name}",
                'due_on' => $schedule->due_on, 'issued_by' => $by?->id,
                'snapshot' => [
                    'schedule' => ['id' => $schedule->uuid, 'name' => $schedule->name, 'version' => $schedule->version, 'installments' => $schedule->installments,
                        'late_fee_amount' => (float) $schedule->late_fee_amount, 'late_fee_after' => $schedule->late_fee_after?->toDateString()],
                    'student' => ['matric_no' => $student->matric_no, 'student_no' => $student->student_no] + $this->assessment->facts($student, $schedule),
                ],
            ]);
            foreach ($lines as $line) {
                $this->appendLine($invoice, 'charge', $line->item->name, (float) $line->amount, $line->item, null, $line->mandatory, post: false);
            }
            $invoice->refresh();
            $this->ledger->post($invoice, 'charge', "Invoice {$invoice->invoice_no}: {$invoice->description}", (float) $invoice->total, 0);

            return $invoice;
        });
    }

    /** A one-line invoice, used for admission fees and other single charges. */
    public function issueSingle(Person $person, ?Student $student, string $itemCode, float $amount, string $purpose, string $description, ?int $sessionId = null, ?User $by = null): Invoice
    {
        $item = FeeItem::where('code', $itemCode)->first()
            ?? throw ValidationException::withMessages(['fee_item' => "Fee item {$itemCode} is not configured."]);

        return DB::transaction(function () use ($person, $student, $item, $amount, $purpose, $description, $sessionId, $by) {
            $invoice = $this->create([
                'person_id' => $person->id, 'student_id' => $student?->id, 'academic_session_id' => $sessionId, 'purpose' => $purpose,
                'description' => $description, 'issued_by' => $by?->id, 'snapshot' => ['item' => $item->code, 'amount' => $amount],
            ]);
            $this->appendLine($invoice, 'charge', $item->name, $amount, $item, null, true, post: false);
            $invoice->refresh();
            $this->ledger->post($invoice, 'charge', "Invoice {$invoice->invoice_no}: {$description}", $amount, 0);

            return $invoice;
        });
    }

    public function cancel(Invoice $invoice, string $reason, User $by): Invoice
    {
        return DB::transaction(function () use ($invoice, $reason, $by) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            if ($invoice->status === 'cancelled') {
                throw ValidationException::withMessages(['invoice' => 'This invoice is already cancelled.']);
            }
            if ((float) $invoice->amount_paid > 0 || $invoice->transactions()->where('status', 'pending')->where('gateway', 'bank')->exists()) {
                throw ValidationException::withMessages(['invoice' => 'An invoice with payments cannot be cancelled. Refund or adjust it instead.']);
            }
            $invoice->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $by->id, 'cancel_reason' => $reason]);
            $this->ledger->post($invoice, 'cancellation', "Invoice {$invoice->invoice_no} cancelled: {$reason}", 0, (float) $invoice->total);

            return $invoice;
        });
    }

    /** An approved waiver, scholarship, discount or sponsorship reduces the invoice through a new line. */
    public function applyAdjustment(FeeAdjustment $adjustment): void
    {
        $invoice = $adjustment->invoice;
        $label = ucfirst($adjustment->kind).($adjustment->sponsor ? " ({$adjustment->sponsor})" : '');
        $this->appendLine($invoice, $adjustment->kind, $label, -(float) $adjustment->amount, null, $adjustment, true);
    }

    /** Adds the schedule's late charge once to each open invoice past its late date. Returns how many were charged. */
    public function applyLateCharges(): int
    {
        $count = 0;
        $schedules = FeeSchedule::where('late_fee_amount', '>', 0)->whereNotNull('late_fee_after')->whereDate('late_fee_after', '<', today())->pluck('id');
        Invoice::whereIn('fee_schedule_id', $schedules)->whereIn('status', ['unpaid', 'part_paid'])
            ->whereDoesntHave('lines', fn ($q) => $q->where('kind', 'late_charge'))->with('schedule')
            ->each(function (Invoice $invoice) use (&$count) {
                $this->appendLine($invoice, 'late_charge', 'Late payment charge', (float) $invoice->schedule->late_fee_amount, null, null, true);
                $count++;
            });

        return $count;
    }

    /** Smallest amount the next payment may be: the next instalment, or the whole balance when there are none. */
    public function minimumPayment(Invoice $invoice): float
    {
        $balance = $invoice->balance();
        $plan = $invoice->snapshot['schedule']['installments'] ?? null;
        if (! $plan) {
            return $balance;
        }
        $charges = (float) $invoice->total;
        $paid = (float) $invoice->amount_paid;
        $cumulative = 0.0;
        foreach ($plan as $step) {
            $cumulative += (float) $step['percent'];
            $due = round($charges * min($cumulative, 100) / 100, 2);
            if ($due > $paid + 0.004) {
                return min(round($due - $paid, 2), $balance);
            }
        }

        return $balance;
    }

    /** Records money received against the invoice; returns true when that settles it. */
    public function applyPayment(Invoice $invoice, float $amount): bool
    {
        $invoice->amount_paid = round((float) $invoice->amount_paid + $amount, 2);
        $this->refreshStatus($invoice);

        return $invoice->status === 'paid';
    }

    public function applyRefund(Invoice $invoice, float $amount): void
    {
        $invoice->amount_paid = round((float) $invoice->amount_paid - $amount, 2);
        $this->refreshStatus($invoice);
    }

    public function appendLine(Invoice $invoice, string $kind, string $description, float $amount, ?FeeItem $item, ?FeeAdjustment $adjustment, bool $mandatory, bool $post = true): InvoiceLine
    {
        $wasPaid = $invoice->status === 'paid';
        $line = $invoice->lines()->create([
            'kind' => $kind, 'description' => $description, 'amount' => round($amount, 2), 'fee_item_id' => $item?->id,
            'fee_adjustment_id' => $adjustment?->id, 'mandatory' => $mandatory,
        ]);
        $invoice->total = round((float) $invoice->total + $amount, 2);
        $this->refreshStatus($invoice);
        if ($post) {
            $this->ledger->post($invoice, $amount >= 0 ? 'charge' : 'adjustment', "{$description} on {$invoice->invoice_no}", max($amount, 0), max(-$amount, 0));
        }
        if (! $wasPaid && $invoice->status === 'paid') {
            DB::afterCommit(fn () => InvoiceSettled::dispatch($invoice->fresh(), null));
        }

        return $line;
    }

    private function create(array $data): Invoice
    {
        $year = now()->year;

        return Invoice::create($data + [
            'invoice_no' => sprintf('INV-%d-%06d', $year, $this->identifiers->next("invoice:{$year}")),
            'currency' => 'NGN', 'total' => 0, 'amount_paid' => 0, 'status' => 'unpaid', 'issued_at' => now(),
        ]);
    }

    private function refreshStatus(Invoice $invoice): void
    {
        if ($invoice->status !== 'cancelled') {
            $balance = (float) $invoice->total - (float) $invoice->amount_paid;
            $invoice->status = match (true) {
                $balance <= 0.004 => 'paid',
                (float) $invoice->amount_paid > 0 => 'part_paid',
                default => 'unpaid',
            };
        }
        $invoice->save();
    }
}
