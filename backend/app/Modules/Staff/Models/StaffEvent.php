<?php

namespace App\Modules\Staff\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\OrgUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffEvent extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    /** Event type => the employment status it leads to (null: no status change). */
    public const TYPES = [
        'confirmation' => null, 'promotion' => null, 'transfer' => null, 'deployment' => null, 'training' => null, 'discipline' => null,
        'secondment' => 'on_leave', 'leave' => 'on_leave', 'resumption' => 'active', 'suspension' => 'suspended', 'reinstatement' => 'active',
        'retirement' => 'exited', 'resignation' => 'exited', 'termination' => 'exited', 'death_in_service' => 'exited', 'other_exit' => 'exited',
    ];

    protected $fillable = ['staff_id', 'type', 'effective_on', 'details', 'before', 'reason', 'status', 'recorded_by', 'applied_at'];

    protected function casts(): array
    {
        return ['effective_on' => 'date', 'details' => 'array', 'before' => 'array', 'applied_at' => 'datetime'];
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->staff->orgUnit;
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
