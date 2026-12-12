<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReconciliationLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['reconciliation_run_id', 'gateway_reference', 'amount', 'paid_on', 'payment_transaction_id', 'outcome', 'detail'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date'];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class, 'payment_transaction_id');
    }
}
