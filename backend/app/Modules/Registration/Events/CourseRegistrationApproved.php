<?php

namespace App\Modules\Registration\Events;

use App\Modules\Registration\Models\CourseRegistration;
use Illuminate\Foundation\Events\Dispatchable;

/** The registration is now the student's official enrolment. Fired after the database commit. */
class CourseRegistrationApproved
{
    use Dispatchable;

    public function __construct(public CourseRegistration $registration) {}
}
