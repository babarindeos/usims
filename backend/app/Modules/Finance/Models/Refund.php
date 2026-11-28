<?php

namespace App\Modules\Finance\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\OrgUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A refund against one successful transaction: approved through the workflow, then paid out and recorded. */
class Refund extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    protected $fillable = ['payment_transaction_id', 'amount', 'reason', 'status', 'requested_by', 'approved_at', 'processed_at', 'processed_by', 'processed_reference'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'approved_at' => 'datetime', 'processed_at' => 'datetime'];
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->transaction?->owningOrgUnit();
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class, 'payment_transaction_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
