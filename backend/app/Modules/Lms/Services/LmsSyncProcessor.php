<?php

namespace App\Modules\Lms\Services;

use App\Modules\Identity\Models\Person;
use App\Modules\Lms\Models\LmsCourseMap;
use App\Modules\Lms\Models\LmsEnrolment;
use App\Modules\Lms\Models\LmsSyncEvent;
use App\Modules\Lms\Models\LmsUserMap;
use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Registry\Models\Student;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Carries out outbox rows against Moodle. Every handler first looks up what already exists in
 * Moodle (by idnumber), so running a row twice never creates a second user, course or enrolment.
 * Failures back off exponentially (1, 2, 4 ... minutes, at most 6 hours) and stop after the
 * configured number of attempts, when an administrator can retry them.
 */
class LmsSyncProcessor
{
    public function __construct(private MoodleClient $moodle, private LmsSettings $settings) {}

    /** Processes due rows; returns how many were attempted. */
    public function sweep(int $limit = 100): int
    {
        if (! $this->moodle->isConfigured()) {
            return 0; // rows wait, untouched, until Moodle is configured
        }
        $ids = LmsSyncEvent::where('status', 'pending')->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            $this->processById($id);
        }

        return $ids->count();
    }

    public function processById(int $id): void
    {
        if (! $this->moodle->isConfigured()) {
            return;
        }
        $event = DB::transaction(function () use ($id) {
            $event = LmsSyncEvent::whereKey($id)->lockForUpdate()->first();
            if (! $event || $event->status !== 'pending' || ($event->next_attempt_at && $event->next_attempt_at->isFuture())) {
                return null;
            }
            $event->update(['status' => 'processing', 'attempts' => $event->attempts + 1]);

            return $event;
        });
        if (! $event) {
            return;
        }
        try {
            $result = $this->handle($event);
            $event->update(['status' => 'succeeded', 'succeeded_at' => now(), 'last_error' => null, 'result' => $result, 'next_attempt_at' => null]);
        } catch (Throwable $e) {
            $max = (int) $this->settings->get('lms_max_attempts');
            $event->update([
                'status' => $event->attempts >= $max ? 'failed' : 'pending',
                'last_error' => mb_substr($e->getMessage(), 0, 2000),
                'next_attempt_at' => now()->addMinutes(min(2 ** ($event->attempts - 1), 360)),
            ]);
        }
    }

    private function handle(LmsSyncEvent $event): array
    {
        $p = $event->payload;

        return match ($event->type) {
            'user.provision' => $this->provision(Person::findOrFail($p['person_id']), $p['kind']),
            'user.suspend' => $this->setSuspended(Person::findOrFail($p['person_id']), $p['kind'], (bool) $p['suspended'], (bool) ($p['existing_only'] ?? false)),
            'course.upsert' => $this->course(CourseOffering::findOrFail($p['offering_id'])),
            'enrol' => $this->enrol($p),
            default => throw new MoodleException("Unknown sync type {$event->type}."),
        };
    }

    /** Finds or creates the person's Moodle user and records the mapping. */
    public function provision(Person $person, string $kind): array
    {
        [$externalId, $email] = $this->identity($person, $kind);
        $map = LmsUserMap::firstOrNew(['person_id' => $person->id, 'kind' => $kind]);
        $username = $map->username ?: mb_strtolower(preg_replace('/[^A-Za-z0-9._@-]/', '-', $externalId));
        $existing = $map->moodle_user_id ? ['id' => $map->moodle_user_id] : $this->moodle->findUser('idnumber', $externalId);
        $fields = ['firstname' => $person->first_name, 'lastname' => $person->surname, 'email' => $email ?: "{$username}@invalid.local", 'idnumber' => $externalId];
        if ($existing) {
            $this->moodle->updateUser(['id' => (int) $existing['id'], 'suspended' => 0] + $fields);
            $id = (int) $existing['id'];
            $created = false;
        } else {
            $auth = (string) $this->settings->get('lms_auth');
            $id = $this->moodle->createUser(['username' => $username, 'auth' => $auth] + ($auth === 'manual' ? ['createpassword' => 1] : []) + $fields);
            $created = true;
        }
        $map->fill(['external_id' => $externalId, 'username' => $username, 'moodle_user_id' => $id, 'suspended' => false, 'last_synced_at' => now()])->save();

        return ['moodle_user_id' => $id, 'created' => $created];
    }

    private function setSuspended(Person $person, string $kind, bool $suspended, bool $existingOnly = false): array
    {
        $map = LmsUserMap::where('person_id', $person->id)->where('kind', $kind)->first();
        if (! $map?->moodle_user_id) {
            if ($suspended || $existingOnly) {
                return ['skipped' => 'No Moodle account exists for this person.'];
            }

            return $this->provision($person, $kind);
        }
        $this->moodle->updateUser(['id' => $map->moodle_user_id, 'suspended' => $suspended ? 1 : 0]);
        $map->update(['suspended' => $suspended, 'last_synced_at' => now()]);

        return ['moodle_user_id' => $map->moodle_user_id, 'suspended' => $suspended];
    }

    /** Finds or creates the Moodle course for an offering (idnumber = offering uuid) and records the mapping. */
    public function course(CourseOffering $offering): array
    {
        $offering->loadMissing(['course', 'semester.session']);
        $map = LmsCourseMap::firstOrNew(['course_offering_id' => $offering->id]);
        $shortname = $offering->lms_shortname ?: str_replace(' ', '', $offering->course->code).'-'.$offering->uuid;
        $fields = [
            'fullname' => "{$offering->course->code} {$offering->course->title} ({$offering->semester->session->name}, {$offering->semester->name}".($offering->group_code !== 'A' ? ", group {$offering->group_code}" : '').')',
            'shortname' => $shortname, 'idnumber' => $offering->uuid,
            'startdate' => $offering->semester->starts_on->startOfDay()->timestamp, 'enddate' => $offering->semester->ends_on->endOfDay()->timestamp,
        ];
        $existing = $map->moodle_course_id ? ['id' => $map->moodle_course_id] : $this->moodle->findCourse('idnumber', $offering->uuid);
        if ($existing) {
            $this->moodle->updateCourse(['id' => (int) $existing['id']] + $fields);
            $id = (int) $existing['id'];
        } else {
            $id = $this->moodle->createCourse($fields + ['categoryid' => (int) $this->settings->get('lms_course_category_id'), 'visible' => 1]);
        }
        $map->fill(['shortname' => $shortname, 'moodle_course_id' => $id, 'last_synced_at' => now()])->save();

        return ['moodle_course_id' => $id];
    }

    /** payload: offering_id, person_id, kind, role (Moodle shortname), state (active, suspended, removed). */
    private function enrol(array $p): array
    {
        $person = Person::findOrFail($p['person_id']);
        $offering = CourseOffering::findOrFail($p['offering_id']);
        $user = LmsUserMap::where('person_id', $person->id)->where('kind', $p['kind'])->value('moodle_user_id');
        if (! $user && $p['state'] !== 'active') {
            return ['skipped' => 'No Moodle account, nothing to remove.'];
        }
        $user ??= $this->provision($person, $p['kind'])['moodle_user_id'];
        $course = LmsCourseMap::where('course_offering_id', $offering->id)->value('moodle_course_id') ?? $this->course($offering)['moodle_course_id'];
        if ($p['state'] === 'removed') {
            $this->moodle->unenrol((int) $user, (int) $course);
        } else {
            $this->moodle->enrol((int) $user, (int) $course, $this->settings->roleId($p['role']), $p['state'] === 'suspended');
        }
        LmsEnrolment::updateOrCreate(
            ['course_offering_id' => $offering->id, 'person_id' => $person->id, 'role' => $p['role']],
            ['state' => $p['state'], 'last_synced_at' => now()],
        );

        return ['moodle_user_id' => (int) $user, 'moodle_course_id' => (int) $course, 'state' => $p['state']];
    }

    /** @return array{0: string, 1: ?string} stable external id and email */
    private function identity(Person $person, string $kind): array
    {
        if ($kind === 'student') {
            $student = Student::where('person_id', $person->id)->latest('id')->firstOrFail();

            return [$student->student_no, $person->email];
        }
        $staff = Staff::where('person_id', $person->id)->latest('id')->firstOrFail();

        return [$staff->staff_no, $staff->institutional_email ?: $person->email];
    }
}
