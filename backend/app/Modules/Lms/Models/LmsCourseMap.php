<?php

namespace App\Modules\Lms\Models;

use Illuminate\Database\Eloquent\Model;

class LmsCourseMap extends Model
{
    protected $fillable = ['course_offering_id', 'shortname', 'moodle_course_id', 'last_synced_at'];

    protected function casts(): array
    {
        return ['last_synced_at' => 'datetime'];
    }
}
