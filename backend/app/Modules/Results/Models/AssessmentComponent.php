<?php

namespace App\Modules\Results\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentComponent extends Model
{
    public $timestamps = false;

    protected $fillable = ['assessment_scheme_id', 'code', 'name', 'max_score', 'sort_order'];

    protected function casts(): array
    {
        return ['max_score' => 'float'];
    }
}
