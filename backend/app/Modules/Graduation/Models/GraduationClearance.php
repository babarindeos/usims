<?php

namespace App\Modules\Graduation\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\OrgUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GraduationClearance extends Model implements BelongsToOrgUnit
{
    use Auditable;

    protected $fillable = ['graduation_candidate_id', 'graduation_clearance_unit_id', 'org_unit_id', 'status', 'remarks', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** The office that clears it; a clearance with no office is cleared by holders of the permission anywhere. */
    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->orgUnit;
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(GraduationClearanceUnit::class, 'graduation_clearance_unit_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(GraduationCandidate::class, 'graduation_candidate_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(GraduationClearanceAction::class)->orderBy('id');
    }
}
