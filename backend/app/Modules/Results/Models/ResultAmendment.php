<?php

namespace App\Modules\Results\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Core\Contracts\BelongsToOrgUnit;
use App\Modules\Core\Support\HasUuid;
use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\OrgUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultAmendment extends Model implements BelongsToOrgUnit
{
    use Auditable, HasUuid;

    protected $fillable = ['student_result_id', 'scores', 'remark', 'reason', 'status', 'requested_by', 'new_result_id', 'applied_at'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'applied_at' => 'datetime'];
    }

    /** Amendments are decided where the course is taught. */
    public function owningOrgUnit(): ?OrgUnit
    {
        return $this->result->offering->orgUnit;
    }

    public function result(): BelongsTo
    {
        return $this->belongsTo(StudentResult::class, 'student_result_id');
    }

    public function newResult(): BelongsTo
    {
        return $this->belongsTo(StudentResult::class, 'new_result_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
