<?php

namespace App\Modules\Finance\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\OrgUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A waiver, scholarship, discount or sponsorship on one invoice; it counts only once approved. */
class FeeAdjustment extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    public const KINDS = ['waiver', 'scholarship', 'discount', 'sponsorship'];

    protected $fillable = ['invoice_id', 'kind', 'amount', 'sponsor', 'reason', 'status', 'requested_by', 'approved_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'approved_at' => 'datetime'];
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->invoice?->owningOrgUnit();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
