<?php

namespace App\Modules\Admissions\Listeners;

use App\Modules\Admissions\Models\AdmissionPayment;
use App\Modules\Finance\Events\BankPaymentRejected;
use App\Modules\Finance\Events\InvoiceSettled;
use App\Modules\Notifications\Services\NotificationService;

/** Admission fees are Finance invoices; the admission side follows the invoice, never the other way round. */
class SyncAdmissionPayment
{
    public function __construct(private NotificationService $notifications) {}

    public function handle(InvoiceSettled|BankPaymentRejected $event): void
    {
        $invoiceId = $event instanceof InvoiceSettled ? $event->invoice->id : $event->transaction->invoice_id;
        $payment = AdmissionPayment::with('application.person.user')->where('invoice_id', $invoiceId)->first();
        if (! $payment || $payment->status === 'verified') {
            return;
        }
        $tx = $event->transaction;
        if ($event instanceof InvoiceSettled) {
            $payment->update([
                'status' => 'verified', 'method' => $tx?->gateway ?? $payment->method, 'reference' => $tx?->gateway_reference ?? $tx?->reference ?? $payment->reference,
                'paid_on' => $tx?->paid_on ?? $tx?->paid_at?->toDateString() ?? $payment->paid_on, 'verified_by' => $tx?->verified_by,
                'verified_at' => now(), 'remarks' => null, 'submitted_at' => $payment->submitted_at ?? now(),
            ]);
        } else {
            $payment->update(['status' => 'rejected', 'remarks' => $tx->remarks, 'verified_by' => $tx->verified_by, 'verified_at' => now()]);
        }
        if ($user = $payment->application->person->user) {
            $this->notifications->send('admission.payment_reviewed', $user, [
                'purpose' => str_replace('_', ' ', $payment->purpose), 'outcome' => $payment->status, 'remarks' => $payment->remarks ?? '',
            ]);
        }
    }
}
