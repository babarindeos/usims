<?php

namespace App\Modules\Finance\Events;

use App\Modules\Finance\Models\PaymentTransaction;
use Illuminate\Foundation\Events\Dispatchable;

class BankPaymentRejected
{
    use Dispatchable;

    public function __construct(public PaymentTransaction $transaction) {}
}
