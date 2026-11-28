<?php

namespace App\Modules\Finance\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'reference' => $this->reference,
            'gateway' => $this->gateway,
            'gateway_reference' => $this->gateway_reference,
            'amount' => (float) $this->amount,
            'amount_received' => $this->amount_received !== null ? (float) $this->amount_received : null,
            'refunded_amount' => (float) $this->refunded_amount,
            'currency' => $this->currency,
            'status' => $this->status,
            'paid_on' => $this->paid_on?->toDateString(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verified_via' => $this->verified_via,
            'verified_by' => $this->verifier?->name,
            'remarks' => $this->remarks,
            'reconciliation_status' => $this->reconciliation_status,
            'created_at' => $this->created_at->toIso8601String(),
            'evidence' => $this->evidence ? ['name' => $this->evidence['name'] ?? 'Evidence', 'url' => $this->evidence['url'] ?? "/api/v1/payments/{$this->uuid}/evidence"] : null,
            'receipt' => $this->receipt ? ['id' => $this->receipt->uuid, 'receipt_no' => $this->receipt->receipt_no, 'issued_at' => $this->receipt->issued_at->toIso8601String()] : null,
            'invoice' => $this->whenLoaded('invoice', fn () => [
                'id' => $this->invoice->uuid, 'invoice_no' => $this->invoice->invoice_no, 'description' => $this->invoice->description, 'purpose' => $this->invoice->purpose,
            ]),
            'payer' => $this->whenLoaded('person', fn () => ['name' => $this->person->fullName(), 'person_no' => $this->person->person_no]),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn ($e) => [
                'type' => $e->type, 'result' => $e->result, 'signature_valid' => $e->signature_valid, 'at' => $e->created_at->toIso8601String(),
            ])),
            'refunds' => $this->whenLoaded('refunds', fn () => $this->refunds->map(fn ($r) => [
                'id' => $r->uuid, 'amount' => (float) $r->amount, 'reason' => $r->reason, 'status' => $r->status, 'processed_reference' => $r->processed_reference,
            ])),
        ];
    }
}
