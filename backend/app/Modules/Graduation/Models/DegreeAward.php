<?php

namespace App\Modules\Graduation\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Programmes\Models\Programme;
use App\Modules\Registry\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DegreeAward extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    public const UPDATED_AT = null;

    protected $fillable = ['graduation_candidate_id', 'student_id', 'programme_id', 'academic_session_id', 'graduation_list_id', 'award_no', 'award', 'programme_name',
        'degree_class', 'degree_class_scheme_id', 'cgpa', 'awarded_on', 'certificate_no', 'certificate_issued_at', 'certificate_issued_by'];

    protected function casts(): array
    {
        return ['cgpa' => 'float', 'awarded_on' => 'date', 'certificate_issued_at' => 'datetime'];
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->programme?->orgUnit;
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }
}
