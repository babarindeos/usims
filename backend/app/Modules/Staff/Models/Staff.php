<?php

namespace App\Modules\Staff\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\Person;
use App\Modules\Institution\Models\OrgUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Staff extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    public const CATEGORIES = ['academic', 'administrative', 'technical', 'professional', 'management', 'contract', 'temporary'];

    public const STATUSES = ['active', 'on_leave', 'suspended', 'exited'];

    protected $table = 'staff';

    public const EMPLOYMENT_TYPES = ['permanent', 'contract', 'temporary', 'visiting', 'part_time'];

    protected $fillable = [
        'person_id', 'staff_no', 'org_unit_id', 'category', 'rank', 'institutional_email', 'employment_status', 'source',
        'appointment_no', 'appointment_date', 'employment_type', 'cadre', 'grade_level', 'step', 'position', 'reporting_officer_id',
        'confirmed_on', 'exited_on', 'exit_reason',
    ];

    protected function casts(): array
    {
        return ['appointment_date' => 'date', 'confirmed_on' => 'date', 'exited_on' => 'date'];
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->orgUnit;
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function reportingOfficer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reporting_officer_id');
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(StaffQualification::class)->orderByDesc('year');
    }

    public function events(): HasMany
    {
        return $this->hasMany(StaffEvent::class)->orderByDesc('effective_on')->orderByDesc('id');
    }

    public function isActive(): bool
    {
        return $this->employment_status === 'active';
    }
}
