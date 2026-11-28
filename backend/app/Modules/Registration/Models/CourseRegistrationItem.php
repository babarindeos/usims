<?php

namespace App\Modules\Registration\Models;

use App\Modules\Curriculum\Models\Course;
use App\Modules\Offerings\Models\CourseOffering;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseRegistrationItem extends Model
{
    protected $fillable = [
        'course_registration_id', 'course_offering_id', 'course_id', 'credit_units', 'category', 'status',
        'added_by_change_id', 'dropped_by_change_id', 'registered_at', 'dropped_at',
    ];

    protected function casts(): array
    {
        return ['registered_at' => 'datetime', 'dropped_at' => 'datetime'];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(CourseRegistration::class, 'course_registration_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
