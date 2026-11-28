<?php

namespace Tests\Feature\Finance;

use App\Modules\Finance\Models\FeeSchedule;
use App\Modules\Finance\Models\FeeScheduleLine;
use Illuminate\Database\QueryException;

class FeeScheduleTest extends FinanceTestCase
{
    public function test_schedule_needs_bursar_approval_and_is_locked_after_submission(): void
    {
        $base = ['academic_session_id' => $this->session2026->id, 'name' => 'Undergraduate fees'];
        $this->actingAs($this->officer)->postJson('/api/v1/fee-schedules', $base + [
            'installments' => [['label' => 'First', 'percent' => 60], ['label' => 'Second', 'percent' => 30]],
        ])->assertUnprocessable()->assertJsonValidationErrors('installments');
        $id = $this->postJson('/api/v1/fee-schedules', $base)->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->postJson("/api/v1/fee-schedules/{$id}/submit")->assertUnprocessable(); // no lines yet
        $this->postJson("/api/v1/fee-schedules/{$id}/lines", ['fee_item' => 'TUITION', 'amount' => 40000])->assertOk();
        $this->patchJson("/api/v1/fee-schedules/{$id}", ['installments' => [['label' => 'First', 'percent' => 60], ['label' => 'Second', 'percent' => 40]]])->assertOk();

        $workflow = $this->postJson("/api/v1/fee-schedules/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'in_review')->json('data.workflow.id');
        $this->postJson("/api/v1/fee-schedules/{$id}/lines", ['fee_item' => 'ICT', 'amount' => 5000])->assertUnprocessable();

        // The maker cannot approve; the Bursar can.
        $this->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertForbidden();
        $this->actingAs($this->bursar)->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertOk();
        $this->getJson("/api/v1/fee-schedules/{$id}")->assertJsonPath('data.status', 'approved');

        // The database refuses edits to an approved schedule's amounts even outside the API.
        $this->expectException(QueryException::class);
        FeeScheduleLine::first()->update(['amount' => 1]);
    }

    public function test_new_version_replaces_the_approved_one_only_when_approved(): void
    {
        $v1 = $this->approvedSchedule();
        $v2 = $this->actingAs($this->officer)->postJson("/api/v1/fee-schedules/{$v1}/new-version")->assertCreated()
            ->assertJsonPath('data.version', 2)->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->postJson("/api/v1/fee-schedules/{$v1}/new-version")->assertUnprocessable();
        $this->assertSame('approved', FeeSchedule::where('uuid', $v1)->value('status'));

        $workflow = $this->postJson("/api/v1/fee-schedules/{$v2}/submit")->assertOk()->json('data.workflow.id');
        $this->actingAs($this->bursar)->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertOk();
        $this->assertSame('retired', FeeSchedule::where('uuid', $v1)->value('status'));
        $this->assertSame('approved', FeeSchedule::where('uuid', $v2)->value('status'));
    }

    public function test_officer_without_approval_permission_cannot_retire(): void
    {
        $id = $this->approvedSchedule();
        $this->actingAs($this->officer)->postJson("/api/v1/fee-schedules/{$id}/retire", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->bursar)->postJson("/api/v1/fee-schedules/{$id}/retire", ['reason' => 'Replaced'])->assertOk()->assertJsonPath('data.status', 'retired');
    }
}
