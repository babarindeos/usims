<?php

namespace App\Modules\Finance\Events;

use App\Modules\Finance\Models\PaymentTransaction;
use Illuminate\Foundation\Events\Dispatchable;

/** A transaction was verified and posted. Raised once per transaction, however often the gateway reports it. */
class PaymentSucceeded
{
    use Dispatchable;

    public function __construct(public PaymentTransaction $transaction) {}
}
