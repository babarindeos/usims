<?php

namespace App\Modules\Lms\Models;

use Illuminate\Database\Eloquent\Model;

class LmsEnrolment extends Model
{
    protected $fillable = ['course_offering_id', 'person_id', 'role', 'state', 'last_synced_at'];

    protected function casts(): array
    {
        return ['last_synced_at' => 'datetime'];
    }
}
