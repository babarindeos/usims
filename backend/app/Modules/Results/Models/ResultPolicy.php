<?php

namespace App\Modules\Results\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Programmes\Models\Programme;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultPolicy extends Model
{
    use Auditable;

    protected $fillable = ['name', 'programme_id', 'grading_scale_id', 'assessment_scheme_id', 'probation_below', 'withdrawal_below', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'probation_below' => 'float', 'withdrawal_below' => 'float'];
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    public function scale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class, 'grading_scale_id');
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(AssessmentScheme::class, 'assessment_scheme_id');
    }
}
