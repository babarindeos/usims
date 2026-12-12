<?php

namespace Tests\Feature\Results;

use App\Modules\Alumni\Models\Alumnus;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Graduation\Models\DegreeAward;
use App\Modules\Graduation\Models\DegreeClassScheme;
use App\Modules\Graduation\Models\GraduationClearanceUnit;
use App\Modules\Graduation\Models\TranscriptIssue;
use App\Modules\Identity\Models\RoleGrant;
use App\Modules\Offerings\Services\OfferingService;
use App\Modules\Registry\Models\Student;
use App\Modules\Results\Models\ResultSheet;
use Database\Seeders\GraduationSetupSeeder;
use Illuminate\Database\QueryException;

class GraduationTest extends ResultsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GraduationSetupSeeder::class);
        app(OfferingService::class)->assignStaff($this->offerings['MTS 101'], $this->lecturerStaff, 'lecturer', $this->departmentOfficer($this->units['csc']));
    }

    /** A two-course programme so one semester of results can complete it. */
    private function shortCurriculum(Student $student): void
    {
        $v = CurriculumVersion::create([
            'programme_id' => $this->csc->id, 'version' => 2, 'title' => 'Short', 'effective_session_id' => $this->session2026->id,
            'duration_years' => 1, 'required_credit_units' => 6, 'min_semester_units' => 1, 'max_semester_units' => 10, 'status' => 'draft',
        ]);
        foreach (['CSC 101', 'MTS 101'] as $code) {
            $v->courses()->create(['course_id' => $this->courses[$code]->id, 'level' => 100, 'semester_sequence' => 1, 'category' => 'core', 'credit_units' => 3]);
        }
        $v->forceFill(['status' => 'published'])->save();
        $student->update(['curriculum_version_id' => $v->id, 'status' => 'active']);
    }

    private function publish(string $code, array $scores): void
    {
        $this->enter($scores, $code)->assertOk();
        $this->actingAs($this->lecturer)->postJson("/api/v1/offerings/{$this->offerings[$code]->uuid}/results/submit")->assertOk();
        $sheet = ResultSheet::where('course_offering_id', $this->offerings[$code]->id)->first();
        $this->approveChain($this->workflowOf($sheet), [$this->reviewer, $this->board, $this->senate]);
        $this->actingAs($this->publisher)->postJson('/api/v1/result-sheets/publish', ['sheets' => [$sheet->uuid]])->assertOk();
    }

    public function test_eligible_student_is_cleared_listed_approved_by_senate_and_becomes_an_alumnus(): void
    {
        $ada = $this->registeredStudent(['CSC 101', 'MTS 101']);
        $this->shortCurriculum($ada);
        $registry = $this->userWith(['graduation.view', 'graduation.manage', 'transcripts.issue', 'students.view']);
        $checks = fn () => collect($this->actingAs($registry)->getJson("/api/v1/students/{$ada->uuid}/graduation-eligibility")->assertOk()->json('data.checks'))->keyBy('check');

        $this->assertFalse($checks()['Results approved for every registered course']['passed']);
        $this->publish('CSC 101', [$ada->uuid => ['TEST' => 18, 'ASSIGNMENT' => 9, 'EXAM' => 50]]); // 77 A
        $this->publish('MTS 101', [$ada->uuid => ['TEST' => 15, 'ASSIGNMENT' => 8, 'EXAM' => 42]]); // 65 B
        $invoice = Invoice::create(['invoice_no' => 'INV-T-1', 'person_id' => $ada->person_id, 'student_id' => $ada->id, 'academic_session_id' => $this->session2026->id,
            'purpose' => 'school_fees', 'description' => 'School fees', 'total' => 50000, 'amount_paid' => 20000, 'status' => 'part_paid', 'issued_at' => now()]);
        $this->assertFalse($checks()['Fees cleared']['passed']);
        $this->postJson('/api/v1/graduation-candidates', ['student_id' => $ada->uuid, 'session_id' => $this->session2026->id])->assertJsonValidationErrors('student');
        $invoice->update(['amount_paid' => 50000, 'status' => 'paid']);
        $eligibility = $this->getJson("/api/v1/students/{$ada->uuid}/graduation-eligibility")->json('data');
        $this->assertTrue($eligibility['eligible']);
        $this->assertEquals(4.5, $eligibility['cgpa']);
        $this->assertSame('First Class', $eligibility['degree_class']);

        // Nominate: one clearance per configured unit, resolved to the student's department and faculty.
        $candidate = $this->postJson('/api/v1/graduation-candidates', ['student_id' => $ada->uuid, 'session_id' => $this->session2026->id])->assertCreated()->json('data');
        $this->postJson('/api/v1/graduation-candidates', ['student_id' => $ada->uuid, 'session_id' => $this->session2026->id])->assertJsonValidationErrors('student');
        $this->assertSame(['cleared' => 0, 'refused' => 0, 'total' => 2], $candidate['clearance']);
        $dept = $this->userWith(['graduation.clear'], $this->units['csc']);
        $otherDept = $this->userWith(['graduation.clear'], $this->units['mts']);
        $faculty = $this->userWith(['graduation.clear'], $this->units['college']);
        $this->assertCount(0, $this->actingAs($otherDept)->getJson('/api/v1/graduation-clearances')->json('data'));
        $mine = $this->actingAs($dept)->getJson('/api/v1/graduation-clearances')->assertOk()->json('data');
        $this->assertCount(1, $mine);
        $this->actingAs($otherDept)->postJson("/api/v1/graduation-clearances/{$mine[0]['id']}", ['status' => 'cleared'])->assertForbidden();
        $this->actingAs($dept)->postJson("/api/v1/graduation-clearances/{$mine[0]['id']}", ['status' => 'refused'])->assertJsonValidationErrors('remarks');
        $this->postJson("/api/v1/graduation-clearances/{$mine[0]['id']}", ['status' => 'refused', 'remarks' => 'Project not submitted'])->assertOk();
        $this->postJson("/api/v1/graduation-clearances/{$mine[0]['id']}", ['status' => 'cleared', 'remarks' => 'Project received'])->assertOk()->assertJsonPath('data.candidate_status', 'clearance');
        $facultyItem = collect($this->actingAs($faculty)->getJson('/api/v1/graduation-clearances')->json('data'))->firstWhere('unit', 'Faculty');
        $this->postJson("/api/v1/graduation-clearances/{$facultyItem['id']}", ['status' => 'cleared'])->assertJsonPath('data.candidate_status', 'cleared');
        $history = $this->actingAs($registry)->getJson("/api/v1/graduation-candidates/{$candidate['id']}")->json('data.clearances.0.history');
        $this->assertSame(['pending', 'refused', 'cleared'], array_column($history, 'to'));

        // List, faculty board and senate.
        $list = $this->actingAs($registry)->postJson('/api/v1/graduation-lists', ['session_id' => $this->session2026->id, 'faculty_id' => $this->units['college']->uuid, 'title' => '2026/2027 graduands, College of Sciences', 'award_date' => '2027-07-30'])
            ->assertCreated()->json('data');
        $this->postJson("/api/v1/graduation-lists/{$list['id']}/submit")->assertJsonValidationErrors('list');
        $this->postJson("/api/v1/graduation-lists/{$list['id']}/candidates", ['candidates' => [$candidate['id']]])->assertOk()->assertJsonPath('data.classes.First Class', 1)->assertJsonPath('data.candidates.0.id', $candidate['id']);
        $workflow = $this->postJson("/api/v1/graduation-lists/{$list['id']}/submit")->assertOk()->assertJsonPath('data.status', 'in_review')->json('data.workflow.id');
        $this->postJson("/api/v1/graduation-lists/{$list['id']}/candidates", ['candidates' => [$candidate['id']]])->assertJsonValidationErrors('list');
        $endorser = $this->userWith(['graduation.view', 'graduation.endorse'], $this->units['college']);
        $senate = $this->userWith(['graduation.view', 'graduation.approve']);
        $this->actingAs($senate)->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertForbidden();
        $this->approveChain($workflow, [$endorser, $senate]);

        $award = DegreeAward::where('student_id', $ada->id)->firstOrFail();
        $this->assertSame('2026/BSCCSC/0001', $award->award_no);
        $this->assertSame('First Class', $award->degree_class);
        $this->assertSame('2027-07-30', $award->awarded_on->toDateString());
        $this->assertSame('graduated', $ada->fresh()->status);
        $alumnus = Alumnus::where('student_id', $ada->id)->firstOrFail();
        $this->assertSame('ALU/2026/000001', $alumnus->alumni_no);
        $graduate = $this->userOf($ada);
        $this->assertTrue(RoleGrant::where('user_id', $graduate->id)->whereHas('role', fn ($q) => $q->where('code', 'alumnus'))->exists());

        // The graduate keeps results and updates their alumni profile; the student record stays.
        $this->actingAs($graduate->fresh())->getJson('/api/v1/my/results')->assertOk()->assertJsonPath('data.student.status', 'graduated');
        $this->patchJson('/api/v1/my/alumni', ['employer' => 'Acme Systems', 'occupation' => 'Software engineer', 'association_member' => true])->assertOk()
            ->assertJsonPath('data.association_member', true)->assertJsonPath('data.engagements.0.kind', 'career_update');
        $this->assertNotNull($alumnus->fresh()->association_joined_on);

        // Certificate once; transcript with public verification; both records are permanent.
        $certifier = $this->userWith(['graduation.view', 'graduation.certify']);
        $this->actingAs($certifier)->postJson("/api/v1/degree-awards/{$award->uuid}/certificate")->assertOk()->assertJsonPath('data.certificate_no', 'CERT/2026/000001');
        $this->postJson("/api/v1/degree-awards/{$award->uuid}/certificate")->assertJsonValidationErrors('award');
        $transcript = $this->actingAs($registry)->postJson("/api/v1/students/{$ada->uuid}/transcripts", ['purpose' => 'Postgraduate admission', 'recipient' => 'A university'])
            ->assertCreated()->json('data');
        $this->assertSame('A', $transcript['snapshot']['semesters'][0]['courses'][0]['grade']);
        auth()->forgetGuards();
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/verify/transcripts/{$transcript['verification_code']}")->assertOk()->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.award.class', 'First Class')->assertJsonMissingPath('data.semesters');
        $this->getJson('/api/v1/verify/transcripts/NOPE-NOPE-NOPE')->assertNotFound();
        $this->actingAs($registry)->postJson("/api/v1/transcripts/{$transcript['id']}/revoke", ['reason' => 'Issued in error'])->assertOk();
        $this->getJson("/api/v1/verify/transcripts/{$transcript['verification_code']}")->assertJsonPath('data.valid', false);

        $this->expectException(QueryException::class);
        $award->update(['degree_class' => 'Second Class (Upper Division)']);
    }

    public function test_ineligible_students_are_reported_and_configuration_rules_hold(): void
    {
        $obi = $this->registeredStudent(['CSC 101', 'MTS 101']);
        $this->shortCurriculum($obi);
        $this->publish('CSC 101', [$obi->uuid => ['TEST' => 5, 'ASSIGNMENT' => 2, 'EXAM' => 20]]); // F
        $registry = $this->userWith(['graduation.view', 'graduation.manage']);
        $report = $this->actingAs($registry)->postJson('/api/v1/graduation-candidates/bulk', ['session_id' => $this->session2026->id])->assertOk()->json('data');
        $this->assertSame(0, $report['nominated']);
        $this->assertContains('No failed courses outstanding', $report['not_eligible'][0]['reasons']);
        $mine = $this->actingAs($this->userOf($obi))->getJson('/api/v1/my/graduation')->assertOk()->json('data');
        $this->assertFalse($mine['eligible']);
        $this->assertNull($mine['candidate']);

        $config = $this->userWith(['graduation.configure', 'graduation.view']);
        $scheme = DegreeClassScheme::value('id');
        $this->actingAs($config)->postJson('/api/v1/graduation-clearance-units', ['code' => 'LIB', 'name' => 'Library', 'target' => 'fixed'])->assertJsonValidationErrors('org_unit_id');
        $this->postJson('/api/v1/graduation-clearance-units', ['code' => 'LIB', 'name' => 'Library', 'target' => 'fixed', 'org_unit_id' => $this->units['uni']->uuid])->assertCreated();
        $this->assertSame(3, GraduationClearanceUnit::where('active', true)->count());
        $this->postJson('/api/v1/graduation-policies', ['name' => 'Second default', 'degree_class_scheme_id' => $scheme])->assertJsonValidationErrors('programme_id');
        $this->postJson('/api/v1/graduation-policies', ['name' => 'CSC', 'programme_id' => $this->csc->uuid, 'degree_class_scheme_id' => $scheme, 'min_cgpa' => 2.0, 'min_semesters' => 8])->assertCreated();
        $checks = collect($this->actingAs($registry)->getJson("/api/v1/students/{$obi->uuid}/graduation-eligibility")->json('data.checks'))->keyBy('check');
        $this->assertFalse($checks['Programme duration']['passed']);
        $this->actingAs($this->userWith(['graduation.view']))->postJson('/api/v1/graduation-policies', ['name' => 'X', 'degree_class_scheme_id' => $scheme])->assertForbidden();
        $this->assertSame(0, TranscriptIssue::count());

        // Number formats are configuration with validation of their tokens.
        $this->actingAs($config)->getJson('/api/v1/graduation-config')->assertJsonPath('data.formats.award', '{YEAR}/{PROG}/{SEQ:4}');
        $this->putJson('/api/v1/graduation-config/number-formats', ['award' => '{YEAR}/{PROG}', 'certificate' => 'CERT/{SEQ:6}', 'alumni' => 'ALU/{PROG}/{SEQ:5}'])
            ->assertJsonValidationErrors(['award', 'alumni']);
        $this->putJson('/api/v1/graduation-config/number-formats', ['award' => 'DA/{SESSION}/{SEQ:5}', 'certificate' => 'C-{YEAR}-{SEQ:6}', 'alumni' => 'AL/{SESSION}/{SEQ:4}'])
            ->assertOk()->assertJsonPath('data.alumni', 'AL/{SESSION}/{SEQ:4}');
        $this->actingAs($registry)->putJson('/api/v1/graduation-config/number-formats', ['award' => 'X{SEQ:2}', 'certificate' => 'Y{SEQ:2}', 'alumni' => 'Z{SEQ:2}'])->assertForbidden();
    }
}
