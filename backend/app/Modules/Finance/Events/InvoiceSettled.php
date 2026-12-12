<?php

namespace App\Modules\Finance\Events;

use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\PaymentTransaction;
use Illuminate\Foundation\Events\Dispatchable;

/** An invoice reached a zero balance. Other modules (admissions, registration) react to this, never to a flag. */
class InvoiceSettled
{
    use Dispatchable;

    public function __construct(public Invoice $invoice, public ?PaymentTransaction $transaction) {}
}
