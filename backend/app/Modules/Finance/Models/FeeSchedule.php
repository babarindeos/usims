<?php

namespace App\Modules\Finance\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\AcademicSession;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeeSchedule extends Model
{
    use Auditable, HasUuid;

    public const STATUSES = ['draft', 'in_review', 'returned', 'approved', 'rejected', 'retired'];

    protected $fillable = [
        'academic_session_id', 'name', 'version', 'based_on_id', 'status', 'due_on', 'late_fee_amount', 'late_fee_after',
        'installments', 'notes', 'created_by', 'approved_at', 'retired_at', 'retire_reason',
    ];

    protected function casts(): array
    {
        return [
            'due_on' => 'date', 'late_fee_after' => 'date', 'late_fee_amount' => 'decimal:2', 'installments' => 'array',
            'approved_at' => 'datetime', 'retired_at' => 'datetime',
        ];
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(FeeScheduleLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function basedOn(): BelongsTo
    {
        return $this->belongsTo(self::class, 'based_on_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
