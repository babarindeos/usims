<?php

namespace App\Modules\Graduation\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Registry\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TranscriptIssue extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    public $timestamps = false;

    protected $fillable = ['student_id', 'verification_code', 'purpose', 'recipient', 'snapshot', 'issued_by', 'issued_at', 'revoked_at', 'revoked_reason'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'issued_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->student->owningOrgUnit();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
