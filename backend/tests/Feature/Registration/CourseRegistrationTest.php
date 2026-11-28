<?php

namespace Tests\Feature\Registration;

use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Lms\Models\LmsSyncEvent;
use App\Modules\Registration\Models\CourseRegistration;
use App\Modules\Registration\Models\CourseRegistrationItem;
use App\Modules\Registration\Models\RegistrationPolicy;
use App\Modules\Workflow\Models\WorkflowDefinition;
use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Database\QueryException;

class CourseRegistrationTest extends RegistrationTestCase
{
    public function test_student_registers_and_adviser_then_hod_approve(): void
    {
        $student = $this->registrant();
        $view = $this->actingAs($this->userOf($student))->getJson('/api/v1/my/registration')->assertOk()->json('data');
        $this->assertSame($this->first->id, $view['semester']['id']);
        $this->assertTrue(collect($view['eligibility'])->every(fn ($c) => $c['passed']));
        $this->assertSame(['min' => 6, 'max' => 10], $view['limits']);
        $catalogue = collect($view['catalogue'])->keyBy('code');
        $this->assertFalse($catalogue['CSC 107']['available']);
        $this->assertStringContainsString('CSC 001', $catalogue['CSC 107']['reason']);
        $this->assertArrayNotHasKey('CSC 001', $catalogue->all(), 'second-semester course not offered now');

        $this->choose($student, ['CSC 107'])->assertUnprocessable(); // prerequisite missing
        $this->choose($student, ['CSC 101', 'MTS 101', 'GST 101', 'CSC 103', 'CSC 105'])->assertOk()->assertJsonPath('data.units', 12);
        $this->postJson("/api/v1/my/registration/{$this->first->id}/submit")->assertUnprocessable()->assertJsonFragment(['Your load is 12 units; the maximum is 10.']);
        $this->choose($student, ['CSC 101', 'MTS 101', 'GST 101', 'CSC 103'])->assertOk();
        $submitted = $this->postJson("/api/v1/my/registration/{$this->first->id}/submit")->assertOk()->assertJsonPath('data.status', 'in_review')->json('data');
        $this->choose($student, ['CSC 101'])->assertUnprocessable(); // locked while in review

        // The HOD cannot act before the adviser; the adviser, then the HOD approve.
        $workflow = $this->actingAs($this->adviser)->getJson("/api/v1/registrations/{$submitted['id']}")->assertOk()->json('data.workflow.id');
        $this->actingAs($this->hod)->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertForbidden();
        $this->approveAll($workflow);

        $registration = CourseRegistration::where('uuid', $submitted['id'])->first();
        $this->assertSame('approved', $registration->status);
        $this->assertSame(4, $registration->items()->where('status', 'registered')->count());
        $this->assertSame('active', $student->fresh()->status, 'first approved registration activates the student');
        $this->assertSame(1, LmsSyncEvent::where('type', 'user.provision')->count());
        $this->assertSame(4, LmsSyncEvent::where('type', 'enrol')->whereRaw("payload->>'state' = 'active'")->count());
        $this->assertSame(['submitted', 'approved'], $registration->history()->pluck('action')->all());

        $form = $this->actingAs($this->userOf($student))->getJson("/api/v1/registrations/{$submitted['id']}/form")->assertOk()->json('data');
        $this->assertSame(10, $form['total_units']);
        $this->assertCount(2, $form['approvals']);
        $this->actingAs($this->userOf($this->registrant()))->getJson("/api/v1/registrations/{$submitted['id']}/form")->assertNotFound();
    }

    public function test_programme_specific_chain_without_stages_approves_at_once(): void
    {
        WorkflowDefinition::create(['process' => 'course_registration', 'code' => 'csc_auto', 'name' => 'CSC automatic', 'status' => 'active', 'conditions' => ['programme' => 'BSC-CSC', 'level' => 100]]);
        $student = $this->registrant();
        $this->choose($student, ['CSC 101', 'MTS 101'])->assertOk();
        $this->postJson("/api/v1/my/registration/{$this->first->id}/submit")->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_fee_condition_and_closed_window_block_submission(): void
    {
        RegistrationPolicy::query()->update(['fee_requirement' => 'first_installment']);
        $student = $this->registrant();
        $this->choose($student, ['CSC 101', 'MTS 101'])->assertOk();
        $this->postJson("/api/v1/my/registration/{$this->first->id}/submit")->assertUnprocessable()->assertJsonValidationErrors('eligibility');

        // Pay the first instalment of an approved schedule by bank; Bursary verifies.
        $schedule = $this->approvedSchedule([['fee_item' => 'TUITION', 'amount' => 10000]], ['installments' => [['label' => 'First', 'percent' => 50], ['label' => 'Second', 'percent' => 50]]]);
        $invoice = Invoice::where('uuid', $this->invoiceFor($student, $schedule))->first();
        $tx = app(PaymentService::class)->recordBank($invoice, 5000, 'B-1', today()->toDateString(), [], $this->userOf($student));
        $this->actingAs($this->officer)->postJson("/api/v1/payments/{$tx->uuid}/review", ['approve' => true])->assertOk();

        $this->first->update(['registration_closes_on' => today()->subDay()]);
        $errors = $this->actingAs($this->userOf($student))->postJson("/api/v1/my/registration/{$this->first->id}/submit")->assertUnprocessable()->json('errors.eligibility');
        $this->assertCount(1, $errors);
        $this->assertStringStartsWith('Registration window', $errors[0]);
        $this->first->update(['registration_closes_on' => today()->addDay()]);
        $this->postJson("/api/v1/my/registration/{$this->first->id}/submit")->assertOk();
    }

    public function test_credit_exception_allows_overload(): void
    {
        $student = $this->registrant();
        $this->choose($student, ['CSC 101', 'MTS 101', 'GST 101', 'CSC 103', 'CSC 105'])->assertOk();
        $id = CourseRegistration::first()->uuid;
        $this->actingAs($this->adviser)->postJson("/api/v1/registrations/{$id}/exception", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->userWith(['registration.view', 'registration.override']))->postJson("/api/v1/registrations/{$id}/exception", ['reason' => 'Final-year carryover approved by Senate'])->assertOk();
        $this->actingAs($this->userOf($student))->postJson("/api/v1/my/registration/{$this->first->id}/submit")->assertOk()->assertJsonPath('data.units', 12);
    }

    public function test_add_drop_keeps_history_and_queues_moodle_changes(): void
    {
        $student = $this->registrant();
        $this->choose($student, ['CSC 101', 'MTS 101', 'CSC 103'])->assertOk();
        $workflow = $this->postJson("/api/v1/my/registration/{$this->first->id}/submit")->json('data.id');
        $registration = CourseRegistration::where('uuid', $workflow)->first();
        $this->approveAll(WorkflowInstance::where('subject_id', $registration->id)->where('subject_type', $registration->getMorphClass())->value('uuid'));

        $drop = CourseRegistrationItem::where('course_id', $this->courses['CSC 103']->id)->value('id');
        $this->actingAs($this->userOf($student))->postJson("/api/v1/my/registration/{$this->first->id}/changes", ['add' => [$this->offerings['CSC 105']->uuid], 'drop' => [$drop], 'reason' => 'Timetable clash'])->assertOk();
        $this->postJson("/api/v1/my/registration/{$this->first->id}/changes", ['add' => [$this->offerings['GST 101']->uuid], 'reason' => 'Again'])->assertUnprocessable();
        $change = $registration->changes()->first();
        $changeFlow = WorkflowInstance::where('subject_type', $change->getMorphClass())->where('subject_id', $change->id)->value('uuid');
        $this->actingAs($this->adviser)->postJson("/api/v1/workflows/{$changeFlow}/actions", ['action' => 'approve'])->assertOk();

        $this->assertSame('applied', $change->fresh()->status);
        $items = $registration->items()->with('course')->get()->keyBy(fn ($i) => $i->course->code);
        $this->assertSame('dropped', $items['CSC 103']->status);
        $this->assertNotNull($items['CSC 103']->dropped_at);
        $this->assertSame('registered', $items['CSC 105']->status);
        $this->assertSame(8, $registration->fresh()->units());
        $this->assertSame(1, LmsSyncEvent::where('type', 'enrol')->whereRaw("payload->>'state' = 'suspended'")->count());
        $this->assertSame(['submitted', 'approved', 'change_requested', 'change_applied'], $registration->history()->pluck('action')->all());

        // Registered courses are never deleted.
        $this->expectException(QueryException::class);
        $items['CSC 101']->delete();
    }

    public function test_registrations_are_scoped_to_department(): void
    {
        $student = $this->registrant();
        $this->choose($student, ['CSC 101', 'MTS 101'])->assertOk();
        $id = CourseRegistration::first()->uuid;
        $mts = $this->userWith(['registration.view'], $this->units['mts']);
        $this->actingAs($mts)->getJson("/api/v1/registrations/{$id}")->assertForbidden();
        $this->getJson('/api/v1/registrations')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->adviser)->getJson('/api/v1/registrations')->assertJsonCount(1, 'data');
    }
}
