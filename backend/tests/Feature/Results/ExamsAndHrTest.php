<?php

namespace Tests\Feature\Results;

use App\Modules\Exams\Models\ExamVenue;
use App\Modules\Identity\Models\RoleGrant;
use App\Modules\Staff\Models\StaffEvent;
use Illuminate\Database\QueryException;

class ExamsAndHrTest extends ResultsTestCase
{
    public function test_exam_timetable_refuses_clashes_and_reaches_students_once_published(): void
    {
        $ada = $this->registeredStudent(['CSC 101', 'MTS 101']);
        $this->registeredStudent(['CSC 101', 'MTS 101']);
        $officer = $this->userWith(['exams.manage', 'exams.view']);
        $this->actingAs($officer);
        $hall = $this->postJson('/api/v1/exam-venues', ['code' => 'lt1', 'name' => 'Lecture Theatre 1', 'capacity' => 200])->assertCreated()->json('data.id');
        $tiny = $this->postJson('/api/v1/exam-venues', ['code' => 'room1', 'name' => 'Room 1', 'capacity' => 1])->assertCreated()->json('data.id');
        $paper = fn ($code, $venue, $start, $end) => $this->postJson('/api/v1/exams', ['offering_id' => $this->offerings[$code]->uuid, 'venue_id' => $venue, 'starts_at' => $start, 'ends_at' => $end]);

        $paper('CSC 101', $tiny, '2027-01-11 09:00', '2027-01-11 12:00')->assertJsonValidationErrors('venue_id'); // two students, one seat
        $paper('CSC 101', $hall, '2027-03-11 09:00', '2027-03-11 12:00')->assertJsonValidationErrors('starts_at'); // after the semester
        $csc = $paper('CSC 101', $hall, '2027-01-11 09:00', '2027-01-11 12:00')->assertCreated()->json('data');
        $paper('CSC 101', $hall, '2027-01-12 09:00', '2027-01-12 12:00')->assertJsonValidationErrors('offering_id'); // one paper per course
        $paper('MTS 101', $hall, '2027-01-11 11:00', '2027-01-11 13:00')->assertJsonValidationErrors('venue_id'); // hall booked
        ExamVenue::whereKey($tiny)->update(['capacity' => 300]);
        $paper('MTS 101', $tiny, '2027-01-11 11:00', '2027-01-11 13:00')->assertJsonValidationErrors('starts_at'); // students sit both
        $mts = $paper('MTS 101', $tiny, '2027-01-11 14:00', '2027-01-11 16:00')->assertCreated()->json('data');

        $this->postJson("/api/v1/exams/{$csc['id']}/invigilators", ['staff_id' => $this->lecturerStaff->uuid, 'role' => 'chief'])->assertOk();
        $this->patchJson("/api/v1/exams/{$mts['id']}", ['starts_at' => '2027-01-11 10:00', 'ends_at' => '2027-01-11 11:30'])->assertJsonValidationErrors('starts_at');

        $this->assertSame([], $this->actingAs($this->userOf($ada))->getJson('/api/v1/my/exams')->json('data.papers'), 'drafts are not shown');
        $this->actingAs($officer)->postJson("/api/v1/semesters/{$this->first->id}/exams/publish")->assertJsonPath('data.published', 2);
        $this->assertCount(2, $this->actingAs($this->userOf($ada))->getJson('/api/v1/my/exams')->json('data.papers'));
        $this->assertCount(1, $this->actingAs($this->lecturer)->getJson('/api/v1/my/exams')->json('data.duties'));
        $this->actingAs($officer)->getJson("/api/v1/exams/{$csc['id']}/attendance")->assertOk()->assertJsonCount(2, 'data.students');
        $this->deleteJson("/api/v1/exams/{$csc['id']}")->assertUnprocessable();
        $this->actingAs($this->userWith(['exams.view']))->postJson('/api/v1/exam-venues', ['code' => 'X', 'name' => 'X', 'capacity' => 5])->assertForbidden();
    }

    public function test_employment_events_are_approved_applied_and_kept_as_history(): void
    {
        $csc = $this->units['csc'];
        $hr = $this->userWith(['staff.view', 'staff.manage', 'staff.events']);
        $manager = $this->userWith(['staff.view', 'staff.approve_events']);
        $staff = $this->lecturerStaff;
        $this->grant($this->lecturer, ['offerings.view'], $csc);

        $this->actingAs($hr)->patchJson("/api/v1/staff/{$staff->uuid}", ['employment_status' => 'exited'])->assertJsonValidationErrors('employment_status');
        $this->patchJson("/api/v1/staff/{$staff->uuid}", ['grade_level' => 'CONUASS 4', 'appointment_date' => '2018-10-01', 'employment_type' => 'permanent'])->assertOk()->assertJsonPath('data.grade_level', 'CONUASS 4');
        $this->postJson("/api/v1/staff/{$staff->uuid}/qualifications", ['kind' => 'qualification', 'title' => 'PhD Computer Science', 'institution' => 'A university', 'year' => 2015])->assertCreated();

        $this->postJson("/api/v1/staff/{$staff->uuid}/events", ['type' => 'promotion', 'effective_on' => '2026-10-01', 'details' => [], 'reason' => 'Promotion exercise 2026'])->assertJsonValidationErrors('rank');
        $promotion = $this->postJson("/api/v1/staff/{$staff->uuid}/events", ['type' => 'promotion', 'effective_on' => '2026-10-01', 'details' => ['rank' => 'Senior Lecturer', 'grade_level' => 'CONUASS 5'], 'reason' => 'Promotion exercise 2026'])
            ->assertCreated()->json('data');
        $this->postJson("/api/v1/staff/{$staff->uuid}/events", ['type' => 'leave', 'effective_on' => '2026-12-01', 'details' => ['leave_type' => 'annual'], 'reason' => 'Annual leave'])
            ->assertJsonValidationErrors('type'); // one pending event at a time
        $this->postJson("/api/v1/workflows/{$promotion['workflow']['id']}/actions", ['action' => 'approve'])->assertForbidden();
        $this->actingAs($manager)->postJson("/api/v1/workflows/{$promotion['workflow']['id']}/actions", ['action' => 'approve'])->assertOk();
        $staff->refresh();
        $this->assertSame('Senior Lecturer', $staff->rank);
        $this->assertSame('CONUASS 5', $staff->grade_level);
        $event = StaffEvent::where('uuid', $promotion['id'])->first();
        $this->assertSame('applied', $event->status);
        $this->assertSame('CONUASS 4', $event->before['grade_level']);

        // Resignation: assignments are flagged, staff roles end, the student-facing record keeps the history.
        $exit = $this->actingAs($hr)->postJson("/api/v1/staff/{$staff->uuid}/events", ['type' => 'resignation', 'effective_on' => '2026-12-31', 'reason' => 'Resigned to take up another post'])->assertCreated()->json('data');
        $this->actingAs($manager)->postJson("/api/v1/workflows/{$exit['workflow']['id']}/actions", ['action' => 'approve'])->assertOk();
        $staff->refresh();
        $this->assertSame('exited', $staff->employment_status);
        $this->assertSame('2026-12-31', $staff->exited_on->toDateString());
        $this->assertNotNull($this->offerings['CSC 101']->staffAssignments()->first()->flagged_at);
        $this->assertSame(0, RoleGrant::where('user_id', $this->lecturer->id)->whereNull('revoked_at')->count());
        $this->actingAs($this->lecturer->fresh())->getJson('/api/v1/my/teaching')->assertForbidden();
        $this->actingAs($hr)->getJson("/api/v1/staff/{$staff->uuid}")->assertOk()->assertJsonCount(2, 'data.events')->assertJsonCount(1, 'data.qualifications');
        $this->postJson("/api/v1/staff/{$staff->uuid}/events", ['type' => 'training', 'effective_on' => '2027-01-10', 'details' => ['title' => 'x'], 'reason' => 'After exit'])->assertJsonValidationErrors('type');
        $this->getJson('/api/v1/staff-events?type=resignation')->assertJsonPath('meta.total', 1);

        $this->expectException(QueryException::class);
        $event->update(['reason' => 'rewritten']);
    }
}
