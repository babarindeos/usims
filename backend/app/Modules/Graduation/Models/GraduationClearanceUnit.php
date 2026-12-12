<?php

namespace App\Modules\Graduation\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Institution\Models\OrgUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GraduationClearanceUnit extends Model
{
    use Auditable;

    public const TARGETS = ['fixed', 'department', 'faculty'];

    protected $fillable = ['code', 'name', 'target', 'org_unit_id', 'instructions', 'sort_order', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }
}
