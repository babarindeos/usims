<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeScheduleLine extends Model
{
    protected $fillable = ['fee_schedule_id', 'fee_item_id', 'amount', 'mandatory', 'conditions', 'sort_order'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'mandatory' => 'boolean', 'conditions' => 'array'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(FeeItem::class, 'fee_item_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(FeeSchedule::class, 'fee_schedule_id');
    }
}
