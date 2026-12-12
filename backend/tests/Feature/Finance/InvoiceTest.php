<?php

namespace Tests\Feature\Finance;

use App\Modules\Finance\Models\FeeAdjustment;
use App\Modules\Finance\Models\FeeScheduleLine;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\InvoiceLine;
use App\Modules\Finance\Services\InvoiceService;
use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;

class InvoiceTest extends FinanceTestCase
{
    public function test_invoice_lines_follow_the_schedule_conditions(): void
    {
        $returningSession = $this->academicSession('2025/2026');
        $other = $this->programme($this->units['mts'], 'BSC-MTS');
        $schedule = $this->approvedSchedule([
            ['fee_item' => 'TUITION', 'amount' => 40000],
            ['fee_item' => 'MEDICAL', 'amount' => 3000, 'conditions' => ['entry' => 'new']],
            ['fee_item' => 'LABORATORY', 'amount' => 7000, 'conditions' => ['programmes' => ['BSC-CSC'], 'levels' => [200]]],
            ['fee_item' => 'LIBRARY', 'amount' => 20000, 'conditions' => ['residency' => 'international']],
            ['fee_item' => 'ICT', 'amount' => 2500, 'conditions' => ['org_units' => [$this->units['college']->uuid]]],
            ['fee_item' => 'HOSTEL', 'amount' => 30000, 'mandatory' => false],
        ]);

        $fresher = $this->student();
        $invoice = Invoice::where('uuid', $this->invoiceFor($fresher, $schedule))->first();
        $this->assertEqualsCanonicalizing(['Tuition', 'Medical services', 'ICT services'], $invoice->lines->pluck('description')->all());
        $this->assertSame(45500.0, (float) $invoice->total);
        $this->assertSame('new', $invoice->snapshot['student']['entry']);

        $returning = $this->student($this->csc, 200, $returningSession->id, 'Ghanaian');
        $hostel = FeeScheduleLine::whereHas('item', fn ($q) => $q->where('code', 'HOSTEL'))->value('id');
        $invoice = Invoice::where('uuid', $this->invoiceFor($returning, $schedule, [$hostel]))->first();
        $this->assertEqualsCanonicalizing(['Tuition', 'Laboratory', 'Library', 'ICT services', 'Hostel accommodation'], $invoice->lines->pluck('description')->all());
        $this->assertSame(99500.0, (float) $invoice->total);

        // Bulk generation skips students already invoiced and reaches the rest.
        $this->student($other);
        $this->actingAs($this->officer)->postJson('/api/v1/invoices/generate', ['schedule_id' => $schedule])->assertOk()->assertJsonPath('data.issued', 1);
        $this->postJson('/api/v1/invoices/generate', ['schedule_id' => $schedule])->assertJsonPath('data.issued', 0);
        $this->actingAs($this->userOf($fresher))->postJson('/api/v1/my/invoices', ['schedule_id' => $schedule])->assertUnprocessable();
    }

    public function test_draft_schedule_cannot_be_invoiced(): void
    {
        $id = $this->actingAs($this->officer)->postJson('/api/v1/fee-schedules', ['academic_session_id' => $this->session2026->id, 'name' => 'Draft fees'])->json('data.id');
        $this->postJson('/api/v1/invoices/generate', ['schedule_id' => $id])->assertUnprocessable();
        $this->actingAs($this->userOf($this->student()))->postJson('/api/v1/my/invoices', ['schedule_id' => $id])->assertUnprocessable();
    }

    public function test_installments_set_the_minimum_payment_and_late_charge_is_added_once(): void
    {
        $schedule = $this->approvedSchedule([['fee_item' => 'TUITION', 'amount' => 50000]], [
            'installments' => [['label' => 'First', 'percent' => 60], ['label' => 'Balance', 'percent' => 40]],
            'late_fee_amount' => 2500, 'late_fee_after' => now()->subDay()->toDateString(),
        ]);
        $student = $this->student();
        $id = $this->invoiceFor($student, $schedule);
        $this->getJson("/api/v1/my/invoices/{$id}")->assertJsonPath('data.minimum_payment', 30000);
        // Bank payment below the first instalment is refused.
        $this->postJson("/api/v1/my/invoices/{$id}/bank-payments", $this->teller(20000))->assertUnprocessable()->assertJsonValidationErrors('amount');

        $service = app(InvoiceService::class);
        $this->assertSame(1, $service->applyLateCharges());
        $this->assertSame(0, $service->applyLateCharges());
        $this->assertSame(52500.0, (float) Invoice::where('uuid', $id)->value('total'));
    }

    public function test_waiver_needs_approval_and_lines_are_append_only(): void
    {
        $student = $this->student();
        $id = $this->invoiceFor($student, $this->approvedSchedule());
        $this->actingAs($this->officer)->postJson("/api/v1/invoices/{$id}/adjustments", ['kind' => 'waiver', 'amount' => 50000, 'reason' => 'Too much'])->assertUnprocessable();
        $this->postJson("/api/v1/invoices/{$id}/adjustments", ['kind' => 'scholarship', 'amount' => 15000, 'sponsor' => 'State scholarship board', 'reason' => 'Award letter 12'])->assertOk();
        $this->assertSame(45000.0, (float) Invoice::where('uuid', $id)->value('total'), 'nothing changes before approval');

        $adjustment = FeeAdjustment::first();
        $workflow = WorkflowInstance::where('subject_type', $adjustment->getMorphClass())->where('subject_id', $adjustment->id)->value('uuid');
        $this->actingAs($this->bursar)->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertOk();
        $this->assertSame(30000.0, (float) Invoice::where('uuid', $id)->value('total'));
        $this->assertSame('approved', $adjustment->fresh()->status);

        $this->expectException(QueryException::class);
        InvoiceLine::first()->update(['amount' => 1]);
    }

    public function test_invoice_access_is_scoped_to_the_programme_org_unit(): void
    {
        $mtsOfficer = $this->userWith(['invoices.view'], $this->units['mts']);
        $id = $this->invoiceFor($this->student(), $this->approvedSchedule());
        $this->actingAs($mtsOfficer)->getJson("/api/v1/invoices/{$id}")->assertForbidden();
        $this->getJson('/api/v1/invoices')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->userWith(['invoices.view'], $this->units['college']))->getJson("/api/v1/invoices/{$id}")->assertOk();
        // Another student cannot see it in the portal.
        $this->actingAs($this->userOf($this->student()))->getJson("/api/v1/my/invoices/{$id}")->assertNotFound();
    }

    protected function teller(float $amount, string $ref = 'TLR-001'): array
    {
        return ['amount' => $amount, 'reference' => $ref, 'paid_on' => now()->toDateString(), 'file' => UploadedFile::fake()->create('teller.pdf', 50, 'application/pdf')];
    }
}
