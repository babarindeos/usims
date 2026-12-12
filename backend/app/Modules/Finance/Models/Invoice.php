<?php

namespace App\Modules\Finance\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\Person;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Institution\Models\Semester;
use App\Modules\Registry\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    protected $fillable = [
        'invoice_no', 'person_id', 'student_id', 'academic_session_id', 'semester_id', 'fee_schedule_id', 'purpose', 'description',
        'currency', 'total', 'amount_paid', 'status', 'due_on', 'snapshot', 'issued_at', 'issued_by', 'cancelled_at', 'cancelled_by', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2', 'amount_paid' => 'decimal:2', 'due_on' => 'date', 'snapshot' => 'array',
            'issued_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function balance(): float
    {
        return round((float) $this->total - (float) $this->amount_paid, 2);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['unpaid', 'part_paid'], true);
    }

    /** Student invoices belong to the programme's department; others only to global grants. */
    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->student?->programme?->orgUnit;
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(FeeSchedule::class, 'fee_schedule_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class)->orderByDesc('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class)->orderBy('id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(FeeAdjustment::class)->orderByDesc('id');
    }
}
