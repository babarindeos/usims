<?php

namespace App\Modules\Lms\Listeners;

use App\Modules\Lms\Services\LmsOutbox;
use App\Modules\Lms\Services\LmsSettings;
use App\Modules\Offerings\Events\OfferingPublished;
use App\Modules\Offerings\Events\StaffAssigned;
use App\Modules\Offerings\Events\StaffAssignmentEnded;
use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Offerings\Models\CourseOfferingStaff;
use App\Modules\Registration\Events\CourseRegistrationApproved;
use App\Modules\Registration\Events\RegistrationChanged;
use App\Modules\Registration\Models\CourseRegistrationItem;
use App\Modules\Registry\Events\StudentStatusChanged;
use App\Modules\Staff\Events\StaffStatusChanged;
use Illuminate\Support\Facades\DB;

/**
 * Turns USIMS events into Moodle work (PRD 12.3 to 12.10). Nothing here calls Moodle: rows go to
 * the outbox and are delivered by queued jobs, so registration never waits on the LMS.
 */
class QueueMoodleSync
{
    public function __construct(private LmsOutbox $outbox, private LmsSettings $settings) {}

    public function handle(object $event): void
    {
        DB::transaction(fn () => match (true) {
            $event instanceof CourseRegistrationApproved => $this->registered($event),
            $event instanceof RegistrationChanged => $this->changed($event),
            $event instanceof StudentStatusChanged => $this->status($event),
            $event instanceof StaffStatusChanged => $this->staffStatus($event),
            $event instanceof OfferingPublished => $this->published($event->offering),
            $event instanceof StaffAssigned => $this->staff($event->assignment, 'active'),
            $event instanceof StaffAssignmentEnded => $this->staff($event->assignment, $this->dropState()),
            default => null,
        });
    }

    private function registered(CourseRegistrationApproved $event): void
    {
        $student = $event->registration->student;
        $items = CourseRegistrationItem::with('course')->where('course_registration_id', $event->registration->id)->where('status', 'registered')->get();
        foreach ($items as $item) {
            $this->enrolStudent($student->person_id, $student->matric_no, $item, 'active');
        }
    }

    private function changed(RegistrationChanged $event): void
    {
        $student = $event->registration->student;
        foreach (CourseRegistrationItem::with('course')->whereIn('id', $event->addedItemIds)->get() as $item) {
            $this->enrolStudent($student->person_id, $student->matric_no, $item, 'active');
        }
        foreach (CourseRegistrationItem::with('course')->whereIn('id', $event->droppedItemIds)->get() as $item) {
            $this->enrolStudent($student->person_id, $student->matric_no, $item, $this->dropState());
        }
    }

    private function status(StudentStatusChanged $event): void
    {
        $student = $event->student;
        $eligible = in_array($event->to, (array) $this->settings->get('lms_provision_statuses'), true);
        $eligible
            ? $this->outbox->record('user.provision', "Provision Moodle account for {$student->matric_no}", ['person_id' => $student->person_id, 'kind' => 'student'])
            : $this->outbox->record('user.suspend', "Suspend Moodle account of {$student->matric_no} ({$event->to})", ['person_id' => $student->person_id, 'kind' => 'student', 'suspended' => true]);
    }

    /**
     * A leaver's Moodle account is suspended (PRD 12.9); a leaver who returns is reinstated. Staff who
     * never had a Moodle account get none from this: they are provisioned when assigned to a course.
     */
    private function staffStatus(StaffStatusChanged $event): void
    {
        $staff = $event->staff;
        if ($event->to === 'exited') {
            $this->outbox->record('user.suspend', "Suspend Moodle account of {$staff->staff_no} (exited)", ['person_id' => $staff->person_id, 'kind' => 'staff', 'suspended' => true]);
        } elseif ($event->from === 'exited' && $event->to === 'active') {
            $this->outbox->record('user.suspend', "Reinstate Moodle account of {$staff->staff_no}", ['person_id' => $staff->person_id, 'kind' => 'staff', 'suspended' => false, 'existing_only' => true]);
        }
    }

    private function published(CourseOffering $offering): void
    {
        $offering->loadMissing('course');
        $this->outbox->record('course.upsert', "Create or update Moodle course for {$offering->course->code} ({$offering->lms_shortname})", ['offering_id' => $offering->id]);
        foreach (CourseOfferingStaff::where('course_offering_id', $offering->id)->where('status', 'active')->get() as $assignment) {
            $this->staff($assignment, 'active');
        }
    }

    private function staff(CourseOfferingStaff $assignment, string $state): void
    {
        $assignment->loadMissing(['offering.course', 'staff']);
        if ($assignment->offering->status !== 'published') {
            return; // the course reaches Moodle when the offering is published, with its staff
        }
        $role = $this->settings->get('lms_role_map')[$assignment->role] ?? null;
        if (! $role) {
            return; // this teaching role has no Moodle role
        }
        $this->outbox->record('enrol', sprintf('%s %s as %s on %s', $state === 'active' ? 'Enrol' : ucfirst($state), $assignment->staff->staff_no, $role, $assignment->offering->course->code), [
            'offering_id' => $assignment->course_offering_id, 'person_id' => $assignment->staff->person_id, 'kind' => 'staff', 'role' => $role, 'state' => $state,
        ]);
    }

    private function enrolStudent(int $personId, ?string $matric, CourseRegistrationItem $item, string $state): void
    {
        $this->outbox->record('enrol', sprintf('%s %s on %s', $state === 'active' ? 'Enrol' : ucfirst($state), $matric, $item->course->code), [
            'offering_id' => $item->course_offering_id, 'person_id' => $personId, 'kind' => 'student', 'role' => 'student', 'state' => $state,
        ]);
    }

    private function dropState(): string
    {
        return $this->settings->get('lms_drop_action') === 'unenrol' ? 'removed' : 'suspended';
    }
}
