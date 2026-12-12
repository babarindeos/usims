<?php

namespace Tests\Feature\Results;

use App\Modules\Identity\Models\User;
use App\Modules\Offerings\Services\OfferingService;
use App\Modules\Registry\Models\Student;
use App\Modules\Results\Models\ResultSheet;
use App\Modules\Staff\Models\Staff;
use App\Modules\Workflow\Models\WorkflowInstance;
use Database\Seeders\HrSetupSeeder;
use Database\Seeders\ResultsSetupSeeder;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Registration\RegistrationTestCase;

abstract class ResultsTestCase extends RegistrationTestCase
{
    protected User $lecturer;

    protected Staff $lecturerStaff;

    protected User $reviewer;

    protected User $board;

    protected User $senate;

    protected User $publisher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ResultsSetupSeeder::class, HrSetupSeeder::class]);
        $csc = $this->units['csc'];
        $this->lecturerStaff = $this->staff($csc, 'SP900');
        $this->lecturer = User::factory()->create(['person_id' => $this->lecturerStaff->person_id]);
        $this->grant($this->lecturer, ['results.enter', 'offerings.view'], $csc);
        app(OfferingService::class)->assignStaff($this->offerings['CSC 101'], $this->lecturerStaff, 'lecturer', $this->departmentOfficer($csc));
        $this->reviewer = $this->userWith(['results.view', 'results.review', 'results.amend'], $csc);
        $this->board = $this->userWith(['results.view', 'results.endorse'], $this->units['college']);
        $this->senate = $this->userWith(['results.view', 'results.approve']);
        $this->publisher = $this->userWith(['results.view', 'results.publish']);
    }

    /** A student with an approved registration for the given first-semester courses. */
    protected function registeredStudent(array $codes = ['CSC 101', 'MTS 101']): Student
    {
        $student = $this->registrant();
        $this->choose($student, $codes)->assertOk();
        $id = $this->postJson("/api/v1/my/registration/{$this->first->id}/submit")->assertOk()->json('data.id');
        $this->approveAll($this->actingAs($this->adviser)->getJson("/api/v1/registrations/{$id}")->json('data.workflow.id'));

        return $student;
    }

    /** @param array<string, array<string, int|float>|string> $scores matric => component scores, or a remark */
    protected function enter(array $scores, string $code = 'CSC 101'): TestResponse
    {
        $rows = [];
        foreach ($scores as $studentUuid => $value) {
            $rows[] = ['student_id' => $studentUuid] + (is_string($value) ? ['remark' => $value, 'scores' => null] : ['scores' => $value]);
        }

        return $this->actingAs($this->lecturer)->putJson("/api/v1/offerings/{$this->offerings[$code]->uuid}/results", ['rows' => $rows]);
    }

    protected function approveChain(string $workflowUuid, array $approvers): void
    {
        foreach ($approvers as $user) {
            $this->actingAs($user)->postJson("/api/v1/workflows/{$workflowUuid}/actions", ['action' => 'approve', 'remarks' => 'Checked'])->assertOk();
        }
    }

    protected function workflowOf(object $subject): string
    {
        return WorkflowInstance::where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->id)->latest('id')->value('uuid');
    }

    /** Enters, submits, approves through all three stages and publishes CSC 101. */
    protected function publishCsc101(array $scores): void
    {
        $this->enter($scores)->assertOk();
        $this->actingAs($this->lecturer)->postJson("/api/v1/offerings/{$this->offerings['CSC 101']->uuid}/results/submit")->assertOk();
        $sheet = ResultSheet::where('course_offering_id', $this->offerings['CSC 101']->id)->first();
        $this->approveChain($this->workflowOf($sheet), [$this->reviewer, $this->board, $this->senate]);
        $this->actingAs($this->publisher)->postJson('/api/v1/result-sheets/publish', ['sheets' => [$sheet->uuid]])->assertOk();
    }
}
