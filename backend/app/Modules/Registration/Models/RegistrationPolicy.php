<?php

namespace App\Modules\Registration\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Programmes\Models\Programme;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationPolicy extends Model
{
    use Auditable;

    public const FEE_REQUIREMENTS = ['none', 'first_installment', 'full'];

    public const PREREQUISITE_BASES = ['passed', 'registered'];

    protected $fillable = ['name', 'programme_id', 'level', 'min_units', 'max_units', 'fee_requirement', 'require_curriculum', 'include_outstanding', 'prerequisite_basis', 'active'];

    protected function casts(): array
    {
        return ['require_curriculum' => 'boolean', 'include_outstanding' => 'boolean', 'active' => 'boolean'];
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }
}
