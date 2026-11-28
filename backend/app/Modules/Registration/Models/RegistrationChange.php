<?php

namespace App\Modules\Registration\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\OrgUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationChange extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    protected $fillable = ['course_registration_id', 'add_offering_ids', 'drop_item_ids', 'reason', 'status', 'requested_by', 'applied_at'];

    protected function casts(): array
    {
        return ['add_offering_ids' => 'array', 'drop_item_ids' => 'array', 'applied_at' => 'datetime'];
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->registration?->owningOrgUnit();
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(CourseRegistration::class, 'course_registration_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
