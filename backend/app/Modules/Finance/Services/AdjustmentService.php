<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\FeeAdjustment;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Identity\Models\User;
use App\Modules\Workflow\Models\WorkflowInstance;
use App\Modules\Workflow\Services\WorkflowEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Waivers, scholarships, discounts and sponsorships: requested by Bursary, approved by someone else. */
class AdjustmentService
{
    public const PROCESS = 'fee_adjustment_approval';

    public function __construct(private WorkflowEngine $workflows, private InvoiceService $invoices) {}

    public function request(Invoice $invoice, array $data, User $by): FeeAdjustment
    {
        if (! $invoice->isOpen()) {
            throw ValidationException::withMessages(['invoice' => "This invoice is {$invoice->status}."]);
        }
        $pending = (float) $invoice->adjustments()->whereIn('status', ['in_review', 'returned'])->sum('amount');
        if ((float) $data['amount'] > $invoice->balance() - $pending + 0.004) {
            throw ValidationException::withMessages(['amount' => sprintf('At most %s can be adjusted on this invoice.', number_format(max($invoice->balance() - $pending, 0), 2))]);
        }

        return DB::transaction(function () use ($invoice, $data, $by) {
            $adjustment = $invoice->adjustments()->create($data + ['status' => 'in_review', 'requested_by' => $by->id]);
            $this->workflows->start(self::PROCESS, $adjustment, $by, ['kind' => $adjustment->kind], $data['reason']);

            return $adjustment;
        });
    }

    public function syncFromWorkflow(WorkflowInstance $instance): void
    {
        $adjustment = FeeAdjustment::find($instance->subject_id);
        if (! $adjustment) {
            return;
        }
        $status = match ($instance->status) {
            WorkflowInstance::IN_PROGRESS => 'in_review',
            WorkflowInstance::RETURNED => 'returned',
            WorkflowInstance::APPROVED => 'approved',
            WorkflowInstance::REJECTED, WorkflowInstance::CANCELLED => 'rejected',
            default => $adjustment->status,
        };
        if ($status === $adjustment->status) {
            return;
        }
        DB::transaction(function () use ($adjustment, $status) {
            $adjustment->forceFill(['status' => $status, 'approved_at' => $status === 'approved' ? now() : null])->save();
            if ($status === 'approved') {
                $invoice = Invoice::whereKey($adjustment->invoice_id)->lockForUpdate()->first();
                $adjustment->setRelation('invoice', $invoice);
                $this->invoices->applyAdjustment($adjustment);
            }
        });
    }
}
