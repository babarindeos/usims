<?php

namespace App\Modules\Alumni\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\Person;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Programmes\Models\Programme;
use App\Modules\Registry\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Alumnus extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    protected $table = 'alumni';

    /** Fields the graduate keeps up to date themselves. */
    public const SELF_SERVICE = ['email', 'phone', 'address', 'country', 'employer', 'occupation', 'association_member', 'association_chapter', 'consents_to_contact'];

    protected $fillable = ['person_id', 'student_id', 'alumni_no', 'graduation_session_id', 'programme_id', 'faculty_id', 'award', 'degree_class', 'email', 'phone', 'address',
        'country', 'employer', 'occupation', 'association_member', 'association_chapter', 'association_joined_on', 'consents_to_contact'];

    protected function casts(): array
    {
        return ['association_member' => 'boolean', 'consents_to_contact' => 'boolean', 'association_joined_on' => 'date'];
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->programme?->orgUnit;
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class, 'faculty_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'graduation_session_id');
    }

    public function engagements(): HasMany
    {
        return $this->hasMany(AlumniEngagement::class, 'alumnus_id')->orderByDesc('occurred_on');
    }
}
