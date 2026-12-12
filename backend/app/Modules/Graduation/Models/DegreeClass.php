<?php

namespace App\Modules\Graduation\Models;

use Illuminate\Database\Eloquent\Model;

class DegreeClass extends Model
{
    public $timestamps = false;

    protected $fillable = ['degree_class_scheme_id', 'name', 'min_cgpa', 'sort_order'];

    protected function casts(): array
    {
        return ['min_cgpa' => 'float'];
    }
}
