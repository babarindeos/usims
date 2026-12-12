<?php

namespace App\Modules\Finance\Listeners;

use App\Modules\Finance\Events\BankPaymentRejected;
use App\Modules\Finance\Events\PaymentSucceeded;
use App\Modules\Notifications\Services\NotificationService;

/** Tells the payer their payment was receipted, or that a bank payment was not verified. Admission fees are announced by Admissions. */
class NotifyPaymentReceived
{
    public function __construct(private NotificationService $notifications) {}

    public function handle(PaymentSucceeded|BankPaymentRejected $event): void
    {
        $tx = $event->transaction->loadMissing(['invoice', 'receipt', 'person.user']);
        if (in_array($tx->invoice->purpose, ['application_fee', 'acceptance_fee'], true) || ! $tx->person->user) {
            return;
        }
        if ($event instanceof BankPaymentRejected) {
            $this->notifications->send('finance.bank_payment_rejected', $tx->person->user, [
                'reference' => $tx->reference, 'remarks' => $tx->remarks ?? '',
            ], "/fees/invoices/{$tx->invoice->uuid}");

            return;
        }
        $this->notifications->send('finance.payment_received', $tx->person->user, [
            'name' => $tx->person->first_name, 'amount' => number_format((float) $tx->amount_received, 2), 'invoice_no' => $tx->invoice->invoice_no,
            'receipt_no' => $tx->receipt?->receipt_no ?? '', 'balance' => number_format($tx->invoice->balance(), 2),
        ], "/fees/invoices/{$tx->invoice->uuid}");
    }
}
