<?php

namespace Tests\Feature\Finance;

use App\Modules\Admissions\Models\AdmissionCategory;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\RoleGrant;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Identity\Services\PersonService;
use App\Modules\Programmes\Models\Programme;
use App\Modules\Registry\Models\Student;
use Tests\Feature\Admissions\AdmissionsTestCase;

abstract class FinanceTestCase extends AdmissionsTestCase
{
    protected User $officer;

    protected User $bursar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->officer = $this->userWith(['fees.view', 'fees.configure', 'invoices.view', 'invoices.manage', 'payments.view', 'payments.verify',
            'refunds.request', 'refunds.process', 'reconciliation.manage', 'finance.reports', 'students.view']);
        $this->bursar = $this->userWith(['fees.view', 'fees.approve', 'adjustments.approve', 'refunds.approve', 'gateways.manage',
            'invoices.view', 'payments.view', 'payments.verify', 'finance.reports']);
    }

    /** A matriculated student with a portal account holding the seeded student role. */
    protected function student(?Programme $programme = null, int $level = 100, ?int $admissionSessionId = null, ?string $nationality = 'Nigerian'): Student
    {
        static $n = 0;
        $n++;
        $person = app(PersonService::class)->create(['surname' => "Student{$n}", 'first_name' => 'Test', 'email' => "student{$n}@example.test", 'nationality' => $nationality]);
        $user = User::factory()->create(['person_id' => $person->id, 'email' => "student{$n}@example.test"]);
        RoleGrant::create(['user_id' => $user->id, 'role_id' => Role::where('code', 'student')->value('id'), 'scope_type' => RoleGrant::SCOPE_GLOBAL, 'starts_at' => now()->subMinute()]);
        app(AccessService::class)->forget();

        return Student::create([
            'student_no' => sprintf('STU-%06d', $n), 'matric_no' => sprintf('2026/CSC/%04d', $n), 'person_id' => $person->id,
            'programme_id' => ($programme ?? $this->csc)->id, 'admission_category_id' => AdmissionCategory::where('code', 'UTME')->value('id'),
            'admission_session_id' => $admissionSessionId ?? $this->session2026->id, 'entry_level' => $level, 'current_level' => $level,
            'study_mode' => 'FT', 'status' => 'matriculated', 'matriculated_at' => now(),
        ]);
    }

    protected function userOf(Student $student): User
    {
        return User::where('person_id', $student->person_id)->firstOrFail();
    }

    /** Drafts a schedule through the API, submits it and has the Bursar approve it. Returns the schedule uuid. */
    protected function approvedSchedule(array $lines = [['fee_item' => 'TUITION', 'amount' => 40000], ['fee_item' => 'ICT', 'amount' => 5000]], array $attrs = []): string
    {
        $id = $this->actingAs($this->officer)->postJson('/api/v1/fee-schedules', $attrs + [
            'academic_session_id' => $this->session2026->id, 'name' => 'School fees '.uniqid(), 'due_on' => now()->addMonth()->toDateString(),
        ])->assertCreated()->json('data.id');
        foreach ($lines as $line) {
            $this->postJson("/api/v1/fee-schedules/{$id}/lines", $line)->assertOk();
        }
        $workflow = $this->postJson("/api/v1/fee-schedules/{$id}/submit")->assertOk()->json('data.workflow.id');
        $this->actingAs($this->bursar)->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertOk();

        return $id;
    }

    /** Issues the schedule's invoice for a student and returns its uuid. */
    protected function invoiceFor(Student $student, string $schedule, array $optional = []): string
    {
        return $this->actingAs($this->userOf($student))->postJson('/api/v1/my/invoices', ['schedule_id' => $schedule, 'optional_lines' => $optional])
            ->assertCreated()->json('data.id');
    }
}
