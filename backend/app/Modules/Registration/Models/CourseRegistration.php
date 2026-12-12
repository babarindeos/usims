<?php

namespace App\Modules\Registration\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Institution\Models\Semester;
use App\Modules\Registry\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseRegistration extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    protected $fillable = [
        'student_id', 'semester_id', 'academic_session_id', 'level', 'curriculum_version_id', 'status', 'min_units', 'max_units',
        'exception_reason', 'exception_by', 'submitted_at', 'approved_at',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }

    /** Units of courses currently on the registration (selected or registered). */
    public function units(): int
    {
        return (int) $this->items()->where('status', '!=', 'dropped')->sum('credit_units');
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->student?->owningOrgUnit();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(CurriculumVersion::class, 'curriculum_version_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CourseRegistrationItem::class);
    }

    public function liveItems(): HasMany
    {
        return $this->items()->where('status', '!=', 'dropped');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(RegistrationChange::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(RegistrationHistory::class)->orderBy('id');
    }
}
