<?php

namespace App\Modules\Exams\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Institution\Models\Semester;
use App\Modules\Offerings\Models\CourseOffering;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamPaper extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    protected $fillable = ['semester_id', 'course_offering_id', 'exam_venue_id', 'starts_at', 'ends_at', 'status', 'notes'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->offering->orgUnit;
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(ExamVenue::class, 'exam_venue_id');
    }

    public function invigilators(): HasMany
    {
        return $this->hasMany(ExamInvigilator::class);
    }
}
