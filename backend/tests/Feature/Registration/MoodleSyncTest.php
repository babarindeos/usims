<?php

namespace Tests\Feature\Registration;

use App\Modules\Identity\Models\Person;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Institution\Models\Setting;
use App\Modules\Lms\Models\LmsCourseMap;
use App\Modules\Lms\Models\LmsEnrolment;
use App\Modules\Lms\Models\LmsSyncEvent;
use App\Modules\Lms\Models\LmsUserMap;
use App\Modules\Lms\Services\LmsSyncProcessor;
use App\Modules\Registration\Models\CourseRegistration;
use App\Modules\Registry\Models\Student;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Services\StaffService;
use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Moodle is faked at the HTTP boundary only: the real client, processor and outbox run. */
class MoodleSyncTest extends RegistrationTestCase
{
    /** @var array{users: array<int, array>, courses: array<int, array>, enrolments: array<string, array>, calls: list<string>} */
    private array $moodle = ['users' => [], 'courses' => [], 'enrolments' => [], 'calls' => []];

    private bool $down = false;

    private function fakeMoodle(): void
    {
        config(['services.moodle.url' => 'https://moodle.example.test', 'services.moodle.token' => 'test-token']);
        Http::fake(['moodle.example.test/*' => function (Request $request) {
            parse_str($request->body(), $p);
            $fn = $p['wsfunction'];
            $this->moodle['calls'][] = $fn;
            if ($this->down) {
                return Http::response('Service unavailable', 503);
            }

            return Http::response(match ($fn) {
                'core_webservice_get_site_info' => ['sitename' => 'Test Moodle', 'release' => '4.5.3', 'siteurl' => 'https://moodle.example.test', 'functions' => [['name' => 'a'], ['name' => 'b']]],
                'core_user_get_users_by_field' => array_values(array_filter($this->moodle['users'], fn ($u) => $u[$p['field']] === $p['values'][0])),
                'core_user_create_users' => (function () use ($p) {
                    $id = count($this->moodle['users']) + 100;
                    $this->moodle['users'][$id] = ['id' => $id] + $p['users'][0];

                    return [['id' => $id, 'username' => $p['users'][0]['username']]];
                })(),
                'core_course_get_courses_by_field' => ['courses' => array_values(array_filter($this->moodle['courses'], fn ($c) => $c[$p['field']] === $p['value']))],
                'core_course_create_courses' => (function () use ($p) {
                    $id = count($this->moodle['courses']) + 10;
                    $this->moodle['courses'][$id] = ['id' => $id] + $p['courses'][0];

                    return [['id' => $id, 'shortname' => $p['courses'][0]['shortname']]];
                })(),
                'enrol_manual_enrol_users' => (function () use ($p) {
                    $e = $p['enrolments'][0];
                    $this->moodle['enrolments']["{$e['userid']}:{$e['courseid']}"] = $e;

                    return null;
                })(),
                'enrol_manual_unenrol_users' => (function () use ($p) {
                    unset($this->moodle['enrolments']["{$p['enrolments'][0]['userid']}:{$p['enrolments'][0]['courseid']}"]);

                    return null;
                })(),
                'core_user_update_users' => (function () use ($p) {
                    $u = $p['users'][0];
                    $this->moodle['users'][$u['id']] = $u + ($this->moodle['users'][$u['id']] ?? []);

                    return null;
                })(),
                default => null, // update functions return nothing
            });
        }]);
    }

    /** Registers a student for CSC 101 and MTS 101 (6 units) and approves it. */
    private function registered(): Student
    {
        $student = $this->registrant();
        $this->choose($student, ['CSC 101', 'MTS 101'])->assertOk();
        $id = $this->postJson("/api/v1/my/registration/{$this->first->id}/submit")->assertOk()->json('data.id');
        $this->approveAll($this->actingAs($this->adviser)->getJson("/api/v1/registrations/{$id}")->json('data.workflow.id'));

        return $student;
    }

    public function test_events_wait_untouched_while_moodle_is_not_configured(): void
    {
        config(['services.moodle.url' => null, 'services.moodle.token' => null]);
        Http::fake();
        $this->registered();

        $this->assertSame(3, LmsSyncEvent::where('status', 'pending')->where('attempts', 0)->count(), 'one provision and two enrolments');
        $this->assertSame(0, app(LmsSyncProcessor::class)->sweep());
        Http::assertNothingSent();

        $status = $this->actingAs($this->userWith(['integrations.view']))->getJson('/api/v1/integrations/moodle?check=1')->assertOk()->json('data');
        $this->assertFalse($status['connection']['configured']);
        $this->assertFalse($status['connection']['checked']);
        $this->assertSame(3, $status['events']['pending']);
    }

    public function test_approved_registration_creates_user_course_and_enrolments_once(): void
    {
        $this->fakeMoodle();
        $student = $this->registered();
        app(LmsSyncProcessor::class)->sweep();

        $this->assertSame(3, LmsSyncEvent::where('status', 'succeeded')->count());
        $this->assertCount(1, $this->moodle['users']);
        $user = array_values($this->moodle['users'])[0];
        $this->assertSame($student->student_no, $user['idnumber']);
        $this->assertSame('oauth2', $user['auth']);
        $this->assertCount(2, $this->moodle['courses']);
        $this->assertEqualsCanonicalizing(
            [$this->offerings['CSC 101']->uuid, $this->offerings['MTS 101']->uuid],
            array_column($this->moodle['courses'], 'idnumber'),
        );
        $this->assertCount(2, $this->moodle['enrolments']);
        $this->assertSame(['5'], array_values(array_unique(array_map(fn ($e) => (string) $e['roleid'], $this->moodle['enrolments']))));
        $this->assertSame(2, LmsEnrolment::where('state', 'active')->count());

        // Replaying everything with the local mappings lost finds the existing Moodle records.
        LmsUserMap::query()->delete();
        LmsCourseMap::query()->delete();
        LmsSyncEvent::query()->update(['status' => 'pending', 'next_attempt_at' => null]);
        app(LmsSyncProcessor::class)->sweep();
        $this->assertCount(1, $this->moodle['users'], 'no duplicate user');
        $this->assertCount(2, $this->moodle['courses'], 'no duplicate course');
        $this->assertCount(2, $this->moodle['enrolments']);
        $this->assertSame(1, collect($this->moodle['calls'])->filter(fn ($c) => $c === 'core_user_create_users')->count());
        $this->assertSame(1, LmsUserMap::count());
    }

    public function test_failures_back_off_then_fail_and_can_be_retried(): void
    {
        $this->fakeMoodle();
        $this->down = true;
        Setting::updateOrCreate(['key' => 'lms_max_attempts'], ['value' => 2]);
        $this->registered();

        $event = LmsSyncEvent::where('type', 'user.provision')->first();
        $this->assertSame('pending', $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertStringContainsString('HTTP 503', $event->last_error);
        $this->assertTrue($event->next_attempt_at->isFuture());
        $this->assertSame(0, app(LmsSyncProcessor::class)->sweep(), 'not due yet');

        $this->travel(2)->minutes();
        app(LmsSyncProcessor::class)->sweep();
        $this->assertSame('failed', $event->fresh()->status);
        $this->assertSame(3, LmsSyncEvent::where('status', 'failed')->count());

        $viewer = $this->userWith(['integrations.view']);
        $this->actingAs($viewer)->getJson('/api/v1/integrations/moodle/events?status=failed')->assertOk()->assertJsonPath('meta.total', 3);
        $this->actingAs($viewer)->postJson('/api/v1/integrations/moodle/events/retry')->assertForbidden();

        $this->down = false;
        $admin = $this->userWith(['integrations.view', 'integrations.manage']);
        $this->actingAs($admin)->postJson("/api/v1/integrations/moodle/events/{$event->uuid}/retry")->assertOk()->assertJsonPath('data.requeued', 1);
        $this->assertSame('succeeded', $event->fresh()->status);
        $this->actingAs($admin)->postJson('/api/v1/integrations/moodle/events/retry')->assertOk()->assertJsonPath('data.requeued', 2);
        $this->assertSame(3, LmsSyncEvent::where('status', 'succeeded')->count());
        $this->assertCount(2, $this->moodle['enrolments']);

        $status = $this->actingAs($admin)->getJson('/api/v1/integrations/moodle?check=1')->assertOk()->json('data');
        $this->assertTrue($status['connection']['ok']);
        $this->assertSame('Test Moodle', $status['connection']['site']['name']);
        $this->assertSame(['students' => 1, 'staff' => 0, 'courses' => 2], $status['mapped']);
    }

    public function test_dropped_course_is_suspended_and_settings_need_permission(): void
    {
        $this->fakeMoodle();
        $student = $this->registered();
        app(LmsSyncProcessor::class)->sweep();
        $registration = CourseRegistration::where('student_id', $student->id)->first();
        $drop = $registration->items()->where('course_id', $this->courses['MTS 101']->id)->value('id');
        $change = $this->actingAs($this->userOf($student))->postJson("/api/v1/my/registration/{$this->first->id}/changes", ['drop' => [$drop], 'add' => [$this->offerings['CSC 103']->uuid, $this->offerings['CSC 105']->uuid], 'reason' => 'Clash'])->assertOk();
        $change = $registration->changes()->first();
        $workflow = WorkflowInstance::where('subject_type', $change->getMorphClass())->where('subject_id', $change->id)->value('uuid');
        $this->actingAs($this->adviser)->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertOk();
        app(LmsSyncProcessor::class)->sweep();

        $mts = LmsCourseMap::where('course_offering_id', $this->offerings['MTS 101']->id)->value('moodle_course_id');
        $userId = LmsUserMap::where('person_id', $student->person_id)->value('moodle_user_id');
        $this->assertSame(1, (int) $this->moodle['enrolments']["{$userId}:{$mts}"]['suspend']);
        $this->assertSame('suspended', LmsEnrolment::where('course_offering_id', $this->offerings['MTS 101']->id)->value('state'));
        $this->assertSame(3, LmsEnrolment::where('state', 'active')->count(), 'CSC 101 plus the two added courses');

        $this->actingAs($this->userWith(['integrations.view']))->patchJson('/api/v1/integrations/moodle/settings', ['lms_drop_action' => 'unenrol'])->assertForbidden();
        $this->actingAs($this->userWith(['integrations.manage']))->patchJson('/api/v1/integrations/moodle/settings', ['lms_drop_action' => 'unenrol'])
            ->assertOk()->assertJsonPath('data.lms_drop_action', 'unenrol');
        $this->actingAs($this->userWith([]))->getJson('/api/v1/integrations/moodle')->assertForbidden();
    }

    public function test_staff_exit_suspends_their_moodle_account_and_return_reinstates_it(): void
    {
        $this->fakeMoodle();
        $person = Person::create(['surname' => 'Leaver', 'first_name' => 'Test', 'person_no' => 'PER-LV1', 'email' => 'leaver@example.test']);
        $staff = Staff::create(['person_id' => $person->id, 'staff_no' => 'SP-LV1', 'org_unit_id' => OrgUnit::value('id'), 'category' => 'academic', 'employment_status' => 'active', 'source' => 'manual']);
        $id = app(LmsSyncProcessor::class)->provision($person, 'staff')['moodle_user_id'];

        $service = app(StaffService::class);
        $service->update($staff, ['employment_status' => 'exited', 'exited_on' => now()->toDateString(), 'exit_reason' => 'Resigned'], 'Resigned');
        app(LmsSyncProcessor::class)->sweep();
        $this->assertSame(1, (int) $this->moodle['users'][$id]['suspended']);
        $this->assertTrue((bool) LmsUserMap::where('person_id', $person->id)->value('suspended'));

        $service->update($staff->fresh(), ['employment_status' => 'active'], 'Re-engaged');
        app(LmsSyncProcessor::class)->sweep();
        $this->assertSame(0, (int) $this->moodle['users'][$id]['suspended']);
        $this->assertSame(2, LmsSyncEvent::where('type', 'user.suspend')->where('status', 'succeeded')->count());

        // Someone who never had a Moodle account gets none from leaving and returning.
        $other = Staff::create(['person_id' => Person::create(['surname' => 'Other', 'first_name' => 'Test', 'person_no' => 'PER-LV2'])->id, 'staff_no' => 'SP-LV2', 'org_unit_id' => OrgUnit::value('id'), 'category' => 'academic', 'employment_status' => 'exited', 'source' => 'manual']);
        $service->update($other, ['employment_status' => 'active'], 'Re-engaged');
        app(LmsSyncProcessor::class)->sweep();
        $this->assertCount(1, $this->moodle['users']);
    }
}
