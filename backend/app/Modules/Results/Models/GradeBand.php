<?php

namespace App\Modules\Results\Models;

use Illuminate\Database\Eloquent\Model;

class GradeBand extends Model
{
    public $timestamps = false;

    protected $fillable = ['grading_scale_id', 'grade', 'min_score', 'max_score', 'point', 'passed', 'remark'];

    protected function casts(): array
    {
        return ['passed' => 'boolean', 'min_score' => 'float', 'max_score' => 'float', 'point' => 'float'];
    }
}
