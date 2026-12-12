<?php

namespace App\Modules\Finance\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\Person;
use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\OrgUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentTransaction extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    public const STATUSES = ['pending', 'successful', 'failed', 'reversed', 'refunded', 'partially_refunded'];

    protected $fillable = [
        'reference', 'invoice_id', 'person_id', 'student_id', 'gateway', 'gateway_reference', 'amount', 'amount_received', 'refunded_amount',
        'currency', 'status', 'authorization_url', 'verification_response', 'evidence', 'initiated_by', 'paid_on', 'paid_at', 'verified_at',
        'verified_via', 'verified_by', 'remarks', 'reconciliation_status', 'reconciled_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2', 'amount_received' => 'decimal:2', 'refunded_amount' => 'decimal:2', 'verification_response' => 'array',
            'evidence' => 'array', 'paid_on' => 'date', 'paid_at' => 'datetime', 'verified_at' => 'datetime', 'reconciled_at' => 'datetime',
        ];
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->invoice?->owningOrgUnit();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class)->orderBy('id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderByDesc('id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
