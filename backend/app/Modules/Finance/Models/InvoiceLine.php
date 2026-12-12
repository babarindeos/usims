<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['invoice_id', 'fee_item_id', 'fee_adjustment_id', 'kind', 'description', 'amount', 'mandatory'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'mandatory' => 'boolean'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(FeeItem::class, 'fee_item_id');
    }
}
