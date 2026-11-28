<?php

namespace App\Modules\Graduation\Listeners;

use App\Modules\Graduation\Events\DegreeAwarded;
use App\Modules\Notifications\Services\NotificationService;

class NotifyGraduate
{
    public function __construct(private NotificationService $notifications) {}

    public function handle(DegreeAwarded $event): void
    {
        $award = $event->award->loadMissing('student.person.user');
        if ($user = $award->student->person->user) {
            $this->notifications->send('graduation.awarded', $user, [
                'name' => $award->student->person->first_name, 'award' => $award->award, 'programme' => $award->programme_name,
                'class' => $award->degree_class ?? 'no class', 'award_no' => $award->award_no,
            ]);
        }
    }
}
