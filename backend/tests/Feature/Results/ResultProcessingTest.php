<?php

namespace Tests\Feature\Results;

use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Registration\Services\RegistrationRules;
use App\Modules\Results\Models\GradingScale;
use App\Modules\Results\Models\ResultEntry;
use App\Modules\Results\Models\ResultSheet;
use App\Modules\Results\Models\StudentResult;
use App\Modules\Results\Services\AcademicRecord;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ResultProcessingTest extends ResultsTestCase
{
    public function test_lecturer_enters_results_that_pass_the_chain_and_reach_the_student_when_published(): void
    {
        $ada = $this->registeredStudent();
        $obi = $this->registeredStudent();
        $offering = $this->offerings['CSC 101']->uuid;

        // Only the assigned lecturer enters scores.
        $this->actingAs($this->userWith(['results.enter'], $this->units['csc']))->getJson("/api/v1/offerings/{$offering}/results")->assertForbidden();
        $sheet = $this->actingAs($this->lecturer)->getJson("/api/v1/offerings/{$offering}/results")->assertOk()->json('data');
        $this->assertCount(2, $sheet['entries']);
        $this->assertSame(['TEST', 'ASSIGNMENT', 'EXAM'], array_column($sheet['scheme']['components'], 'code'));
        $this->assertTrue($sheet['can']['enter']);

        $this->enter([$ada->uuid => ['TEST' => 25, 'ASSIGNMENT' => 8, 'EXAM' => 50]])->assertUnprocessable(); // test is out of 20
        $this->enter([$ada->uuid => ['TEST' => 18, 'ASSIGNMENT' => 8, 'EXAM' => 52]])->assertOk()
            ->assertJsonPath('data.entries.0.total', 78)->assertJsonPath('data.entries.0.grade', 'A');
        $this->actingAs($this->lecturer)->postJson("/api/v1/offerings/{$offering}/results/submit")->assertUnprocessable()
            ->assertJsonFragment(['Scores are missing for 1 student(s): '.$obi->matric_no.'. Enter every component, or mark the student absent or incomplete.']);
        $this->enter([$obi->uuid => 'absent'])->assertOk();
        $this->actingAs($this->lecturer)->postJson("/api/v1/offerings/{$offering}/results/submit")->assertOk()->assertJsonPath('data.status', 'in_review');
        $this->enter([$obi->uuid => ['TEST' => 10, 'ASSIGNMENT' => 5, 'EXAM' => 40]])->assertUnprocessable(); // locked while in review

        $model = ResultSheet::where('uuid', $sheet['id'])->first();
        $workflow = $this->workflowOf($model);
        $this->actingAs($this->senate)->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertForbidden(); // not its stage yet
        $this->approveChain($workflow, [$this->reviewer, $this->board, $this->senate]);
        $this->assertSame('approved', $model->fresh()->status);
        $this->assertSame(2, StudentResult::where('result_sheet_id', $model->id)->count());

        // Approved but unpublished: invisible to the student, visible to staff.
        $mine = $this->actingAs($this->userOf($ada))->getJson('/api/v1/my/results')->assertOk()->json('data');
        $this->assertSame([], $mine['semesters']);
        $this->actingAs($this->reviewer)->getJson("/api/v1/students/{$ada->uuid}/academic-record")->assertOk()->assertJsonPath('data.semesters.0.courses.0.grade', 'A');

        $this->actingAs($this->userWith(['results.view']))->postJson('/api/v1/result-sheets/publish', ['sheets' => [$sheet['id']]])->assertForbidden();
        $this->actingAs($this->publisher)->postJson('/api/v1/result-sheets/publish', ['sheets' => [$sheet['id']]])->assertOk()->assertJsonPath('data.published', 1);
        $mine = $this->actingAs($this->userOf($ada))->getJson('/api/v1/my/results')->assertOk()->json('data');
        $this->assertSame('A', $mine['semesters'][0]['courses'][0]['grade']);
        $this->assertEquals(5.0, $mine['cgpa']);
        $this->assertSame('good', $mine['standing']['status']);
        $obiRecord = $this->actingAs($this->userOf($obi))->getJson('/api/v1/my/results')->json('data');
        $this->assertSame('F', $obiRecord['semesters'][0]['courses'][0]['grade']);
        $this->assertSame('withdrawal', $obiRecord['standing']['status']);
        $this->assertSame(1, UserNotification::where('user_id', $this->userOf($ada)->id)->where('template_code', 'results.published')->count());

        // History cannot be rewritten underneath the workflow.
        $this->expectException(QueryException::class);
        DB::table('student_results')->where('student_id', $ada->id)->update(['grade' => 'B']);
    }

    public function test_scores_on_a_submitted_sheet_cannot_be_changed_in_the_database(): void
    {
        $ada = $this->registeredStudent(['CSC 101', 'MTS 101']);
        $this->enter([$ada->uuid => ['TEST' => 15, 'ASSIGNMENT' => 5, 'EXAM' => 40]])->assertOk();
        $this->actingAs($this->lecturer)->postJson("/api/v1/offerings/{$this->offerings['CSC 101']->uuid}/results/submit")->assertOk();
        $this->expectException(QueryException::class);
        ResultEntry::query()->update(['total' => 99]);
    }

    public function test_amendment_adds_a_version_and_failed_courses_block_pass_based_prerequisites(): void
    {
        $ada = $this->registeredStudent();
        $this->publishCsc101([$ada->uuid => ['TEST' => 5, 'ASSIGNMENT' => 2, 'EXAM' => 20]]); // 27: F
        $second = $this->semester($this->session2026, 2);
        CourseOffering::create(['course_id' => $this->courses['CSC 002']->id, 'semester_id' => $second->id, 'group_code' => 'A', 'org_unit_id' => $this->units['csc']->id, 'status' => 'published', 'published_at' => now()]);
        $row = fn () => app(RegistrationRules::class)->catalogue($ada->fresh(), $second)->firstWhere('code', 'CSC 002');
        $this->assertFalse($row()['available']);
        $this->assertSame('Needs CSC 101 first.', $row()['reason']);

        $result = StudentResult::where('student_id', $ada->id)->first();
        $this->actingAs($this->userWith(['results.view']))->postJson("/api/v1/student-results/{$result->uuid}/amendments", ['scores' => ['TEST' => 15, 'ASSIGNMENT' => 8, 'EXAM' => 40], 'reason' => 'Examination script was not added'])->assertForbidden();
        $amender = $this->userWith(['results.view', 'results.amend'], $this->units['csc']);
        $this->actingAs($amender)->postJson("/api/v1/student-results/{$result->uuid}/amendments", ['scores' => ['TEST' => 15, 'ASSIGNMENT' => 8, 'EXAM' => 40], 'reason' => 'short'])->assertUnprocessable();
        $amendment = $this->postJson("/api/v1/student-results/{$result->uuid}/amendments", ['scores' => ['TEST' => 15, 'ASSIGNMENT' => 8, 'EXAM' => 40], 'reason' => 'Examination script found after moderation'])
            ->assertCreated()->json('data');
        $this->actingAs($amender)->postJson("/api/v1/student-results/{$result->uuid}/amendments", ['scores' => ['TEST' => 15, 'ASSIGNMENT' => 8, 'EXAM' => 41], 'reason' => 'A second request at once'])->assertUnprocessable();
        $this->approveChain($amendment['workflow']['id'], [$this->reviewer, $this->senate]);

        $current = StudentResult::where('student_id', $ada->id)->current()->first();
        $this->assertSame(2, $current->version);
        $this->assertSame('B', $current->grade); // 63
        $this->assertNotNull($result->fresh()->superseded_at);
        $this->assertSame('F', $result->fresh()->grade, 'the previous value is kept');
        $this->assertNotNull($current->published_at, 'an amended published result stays published');
        $record = $this->actingAs($this->reviewer)->getJson("/api/v1/students/{$ada->uuid}/academic-record")->json('data');
        $this->assertSame('applied', $record['amendments'][0]['status']);
        $this->assertSame('F', $record['history'][0]['grade']);
        $this->assertTrue($row()['available'], 'passing CSC 101 meets the prerequisite');
        $this->assertSame(1, UserNotification::where('user_id', $this->userOf($ada)->id)->where('template_code', 'results.amended')->count());
    }

    public function test_gpa_weighting_outstanding_courses_and_configuration_rules(): void
    {
        $ada = $this->registeredStudent();
        $this->publishCsc101([$ada->uuid => ['TEST' => 10, 'ASSIGNMENT' => 5, 'EXAM' => 35]]); // 50: C, 3 points, 3 units
        $summary = app(AcademicRecord::class)->summary($ada->fresh());
        $this->assertEquals(3.0, $summary['cgpa']);
        $this->assertSame(3, $summary['units_earned']);
        $this->assertFalse($summary['graduation']['eligible']);

        $config = $this->userWith(['results.configure']);
        $this->actingAs($config)->postJson('/api/v1/assessment-schemes', ['code' => 'BAD', 'name' => 'Bad', 'components' => [['code' => 'CA', 'name' => 'CA', 'max_score' => 40], ['code' => 'EX', 'name' => 'Exam', 'max_score' => 50]]])
            ->assertJsonValidationErrors('components');
        $this->postJson('/api/v1/grading-scales', ['code' => 'GAP', 'name' => 'Gappy', 'bands' => [['grade' => 'P', 'min_score' => 50, 'max_score' => 100, 'point' => 1, 'passed' => true], ['grade' => 'F', 'min_score' => 0, 'max_score' => 40, 'point' => 0, 'passed' => false]]])
            ->assertJsonValidationErrors('bands');
        $scale = GradingScale::where('code', 'FIVE_POINT')->first();
        $this->putJson("/api/v1/grading-scales/{$scale->id}", ['name' => 'Changed', 'bands' => [['grade' => 'P', 'min_score' => 40, 'max_score' => 100, 'point' => 1, 'passed' => true], ['grade' => 'F', 'min_score' => 0, 'max_score' => 39, 'point' => 0, 'passed' => false]]])
            ->assertJsonValidationErrors('bands'); // frozen: it graded approved results
        $this->postJson('/api/v1/grading-scales', ['code' => 'PASS_FAIL', 'name' => 'Pass or fail', 'bands' => [['grade' => 'P', 'min_score' => 40, 'max_score' => 100, 'point' => 1, 'passed' => true], ['grade' => 'F', 'min_score' => 0, 'max_score' => 39, 'point' => 0, 'passed' => false]]])
            ->assertCreated();
        $this->actingAs($this->userWith(['results.view']))->postJson('/api/v1/grading-scales', ['code' => 'X', 'name' => 'X', 'bands' => []])->assertForbidden();
    }
}
