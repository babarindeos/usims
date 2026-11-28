<?php

namespace App\Modules\Registry\Listeners;

use App\Modules\Registration\Events\CourseRegistrationApproved;
use App\Modules\Registry\Services\StudentService;

/** A matriculated student becomes active when their first course registration is approved (PRD 12.3). */
class ActivateOnRegistration
{
    public function __construct(private StudentService $students) {}

    public function handle(CourseRegistrationApproved $event): void
    {
        $student = $event->registration->student->fresh();
        if ($student->status === 'matriculated') {
            $this->students->changeStatus($student, 'active', "Course registration approved for {$event->registration->semester->name}, {$event->registration->session->name}", null, null);
        }
    }
}
