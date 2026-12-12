<?php

namespace App\Modules\Finance\Models;

use App\Modules\Core\Support\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Receipt extends Model
{
    use HasUuid;

    public $timestamps = false;

    protected $fillable = ['receipt_no', 'payment_transaction_id', 'invoice_id', 'person_id', 'amount', 'issued_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'issued_at' => 'datetime'];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class, 'payment_transaction_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
