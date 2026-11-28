<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\PaymentTransaction;
use App\Modules\Finance\Models\Refund;
use App\Modules\Identity\Models\User;
use App\Modules\Workflow\Models\WorkflowInstance;
use App\Modules\Workflow\Services\WorkflowEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refunds are requested against a successful transaction, approved through the workflow engine,
 * then paid out by Bursary outside USIMS and recorded here with the bank's reference.
 */
class RefundService
{
    public const PROCESS = 'refund_approval';

    public function __construct(private WorkflowEngine $workflows, private InvoiceService $invoices, private LedgerService $ledger) {}

    public function request(PaymentTransaction $transaction, float $amount, string $reason, User $by): Refund
    {
        if (! in_array($transaction->status, ['successful', 'partially_refunded'], true)) {
            throw ValidationException::withMessages(['payment' => 'Only a successful payment can be refunded.']);
        }
        $open = (float) $transaction->refunds()->whereIn('status', ['in_review', 'returned', 'approved'])->sum('amount');
        $available = (float) $transaction->amount_received - (float) $transaction->refunded_amount - $open;
        if ($amount > $available + 0.004) {
            throw ValidationException::withMessages(['amount' => sprintf('At most %s can still be refunded on this payment.', number_format(max($available, 0), 2))]);
        }

        return DB::transaction(function () use ($transaction, $amount, $reason, $by) {
            $refund = $transaction->refunds()->create(['amount' => $amount, 'reason' => $reason, 'status' => 'in_review', 'requested_by' => $by->id]);
            $this->workflows->start(self::PROCESS, $refund, $by, [], $reason);

            return $refund;
        });
    }

    public function syncFromWorkflow(WorkflowInstance $instance): void
    {
        $refund = Refund::find($instance->subject_id);
        if (! $refund || $refund->status === 'processed') {
            return;
        }
        $status = match ($instance->status) {
            WorkflowInstance::IN_PROGRESS => 'in_review',
            WorkflowInstance::RETURNED => 'returned',
            WorkflowInstance::APPROVED => 'approved',
            WorkflowInstance::REJECTED, WorkflowInstance::CANCELLED => 'rejected',
            default => $refund->status,
        };
        $refund->forceFill(['status' => $status, 'approved_at' => $status === 'approved' ? now() : null])->save();
    }

    /** Records that the approved refund was paid out, and reverses it on the invoice and ledger. */
    public function process(Refund $refund, string $reference, User $by): Refund
    {
        return DB::transaction(function () use ($refund, $reference, $by) {
            $refund = Refund::whereKey($refund->id)->lockForUpdate()->first();
            if ($refund->status !== 'approved') {
                throw ValidationException::withMessages(['refund' => "This refund is {$refund->status}."]);
            }
            $tx = PaymentTransaction::whereKey($refund->payment_transaction_id)->lockForUpdate()->first();
            $refunded = round((float) $tx->refunded_amount + (float) $refund->amount, 2);
            $tx->update(['refunded_amount' => $refunded, 'status' => $refunded + 0.004 >= (float) $tx->amount_received ? 'refunded' : 'partially_refunded']);
            $refund->update(['status' => 'processed', 'processed_at' => now(), 'processed_by' => $by->id, 'processed_reference' => $reference]);
            $invoice = Invoice::whereKey($tx->invoice_id)->lockForUpdate()->first();
            $this->invoices->applyRefund($invoice, (float) $refund->amount);
            $this->ledger->post($invoice, 'refund', "Refund of {$tx->reference} (ref {$reference})", (float) $refund->amount, 0, $tx);

            return $refund;
        });
    }
}
