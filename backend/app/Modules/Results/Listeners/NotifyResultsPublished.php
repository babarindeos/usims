<?php

namespace App\Modules\Results\Listeners;

use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Results\Events\ResultAmended;
use App\Modules\Results\Events\ResultsPublished;
use App\Modules\Results\Models\StudentResult;

/** Tells students when a course result is released to them, or when a released result is amended. */
class NotifyResultsPublished
{
    public function __construct(private NotificationService $notifications) {}

    public function handle(ResultsPublished|ResultAmended $event): void
    {
        if ($event instanceof ResultAmended) {
            if ($event->current->published_at) {
                $this->tell($event->current, 'results.amended');
            }

            return;
        }
        StudentResult::with(['student.person.user', 'course', 'session', 'semester'])->where('result_sheet_id', $event->sheet->id)->current()
            ->each(fn (StudentResult $r) => $this->tell($r, 'results.published'));
    }

    private function tell(StudentResult $r, string $code): void
    {
        $r->loadMissing(['student.person.user', 'course', 'session', 'semester']);
        if ($user = $r->student->person?->user) {
            $this->notifications->send($code, $user, [
                'name' => $r->student->person->fullName(), 'course' => $r->course->code, 'session' => $r->session->name, 'semester' => $r->semester->name,
            ], '/my-results');
        }
    }
}
