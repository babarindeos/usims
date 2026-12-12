<?php

namespace App\Modules\Exams\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Institution\Models\OrgUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamVenue extends Model
{
    use Auditable;

    protected $fillable = ['code', 'name', 'capacity', 'org_unit_id', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }
}
