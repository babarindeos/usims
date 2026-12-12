<?php

namespace App\Modules\Results\Models;

use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Curriculum\Models\Course;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Institution\Models\Semester;
use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Registry\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One version of a student's result in a course. The current version has no superseded_at. */
class StudentResult extends Model implements BelongsToOrgUnit
{
    use HasUuid;

    public const UPDATED_AT = null;

    protected $fillable = [
        'student_id', 'course_id', 'course_offering_id', 'result_sheet_id', 'academic_session_id', 'semester_id', 'level', 'credit_units',
        'scores', 'remark', 'total', 'grade', 'point', 'passed', 'version', 'supersedes_id', 'superseded_at', 'amendment_id', 'published_at',
    ];

    protected function casts(): array
    {
        return ['scores' => 'array', 'passed' => 'boolean', 'total' => 'float', 'point' => 'float', 'superseded_at' => 'datetime', 'published_at' => 'datetime'];
    }

    public function scopeCurrent(Builder $q): Builder
    {
        return $q->whereNull('superseded_at');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->whereNotNull('published_at');
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->student->owningOrgUnit();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(ResultSheet::class, 'result_sheet_id');
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }
}
