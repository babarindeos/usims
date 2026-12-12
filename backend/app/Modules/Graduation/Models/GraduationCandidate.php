<?php

namespace App\Modules\Graduation\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Registry\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GraduationCandidate extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    protected $fillable = ['student_id', 'academic_session_id', 'graduation_list_id', 'status', 'cgpa', 'degree_class', 'units_earned', 'eligibility', 'nominated_by', 'withdrawn_reason'];

    protected function casts(): array
    {
        return ['cgpa' => 'float', 'eligibility' => 'array'];
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->student->owningOrgUnit();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(GraduationList::class, 'graduation_list_id');
    }

    public function clearances(): HasMany
    {
        return $this->hasMany(GraduationClearance::class)->orderBy('id');
    }

    public function award(): HasOne
    {
        return $this->hasOne(DegreeAward::class);
    }
}
