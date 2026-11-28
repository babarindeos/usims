<?php

namespace App\Modules\Lms\Services;

use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Registration\Models\CourseRegistrationItem;
use Illuminate\Support\Facades\DB;

/**
 * Safety net for the outbox: events are recorded right after the business transaction commits, so a
 * crash in between could lose one. This finds official registrations and published offerings that
 * Moodle has never been told about and queues them again. Safe to run at any time.
 */
class LmsReconciler
{
    public function __construct(private LmsOutbox $outbox) {}

    public function run(): array
    {
        $queued = ['courses' => 0, 'enrolments' => 0];
        $known = fn (string $type, array $match) => DB::table('lms_sync_events')->where('type', $type)->where('status', '!=', 'failed')
            ->where(function ($q) use ($match) {
                foreach ($match as $k => $v) {
                    $q->whereRaw("payload->>'{$k}' = ?", [(string) $v]);
                }
            })->exists();

        CourseOffering::with('course')->where('status', 'published')
            ->whereNotExists(fn ($q) => $q->from('lms_course_maps')->whereColumn('lms_course_maps.course_offering_id', 'course_offerings.id')->whereNotNull('moodle_course_id'))
            ->each(function ($o) use ($known, &$queued) {
                if (! $known('course.upsert', ['offering_id' => $o->id])) {
                    $this->outbox->record('course.upsert', "Reconcile: Moodle course for {$o->course->code}", ['offering_id' => $o->id]);
                    $queued['courses']++;
                }
            });

        CourseRegistrationItem::with(['course', 'registration.student'])->where('status', 'registered')
            ->whereHas('registration', fn ($q) => $q->where('status', 'approved'))
            ->each(function ($item) use ($known, &$queued) {
                $student = $item->registration->student;
                $synced = DB::table('lms_enrolments')->where('course_offering_id', $item->course_offering_id)->where('person_id', $student->person_id)->where('role', 'student')->where('state', 'active')->exists();
                if (! $synced && ! $known('enrol', ['offering_id' => $item->course_offering_id, 'person_id' => $student->person_id, 'state' => 'active'])) {
                    $this->outbox->record('enrol', "Reconcile: enrol {$student->matric_no} on {$item->course->code}", [
                        'offering_id' => $item->course_offering_id, 'person_id' => $student->person_id, 'kind' => 'student', 'role' => 'student', 'state' => 'active',
                    ]);
                    $queued['enrolments']++;
                }
            });

        return $queued;
    }
}
