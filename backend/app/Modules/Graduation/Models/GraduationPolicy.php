<?php

namespace App\Modules\Graduation\Models;

use App\Modules\Audit\Models\Auditable;
use App\Modules\Programmes\Models\Programme;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GraduationPolicy extends Model
{
    use Auditable;

    protected $fillable = ['name', 'programme_id', 'degree_class_scheme_id', 'min_cgpa', 'min_semesters', 'require_fees_cleared', 'active'];

    protected function casts(): array
    {
        return ['min_cgpa' => 'float', 'require_fees_cleared' => 'boolean', 'active' => 'boolean'];
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(DegreeClassScheme::class, 'degree_class_scheme_id');
    }
}
