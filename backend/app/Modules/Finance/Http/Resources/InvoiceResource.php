<?php

namespace App\Modules\Finance\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
    public ?array $extra = null;

    public function withExtra(array $extra): static
    {
        $this->extra = $extra;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'invoice_no' => $this->invoice_no,
            'purpose' => $this->purpose,
            'description' => $this->description,
            'payer' => $this->person ? ['name' => $this->person->fullName(), 'person_no' => $this->person->person_no, 'email' => $this->person->email] : null,
            'student' => $this->student ? ['id' => $this->student->uuid, 'matric_no' => $this->student->matric_no, 'programme' => $this->student->programme?->code, 'level' => $this->student->current_level] : null,
            'session' => $this->session?->name,
            'currency' => $this->currency,
            'total' => (float) $this->total,
            'amount_paid' => (float) $this->amount_paid,
            'balance' => $this->balance(),
            'status' => $this->status,
            'due_on' => $this->due_on?->toDateString(),
            'issued_at' => $this->issued_at->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'installments' => $this->snapshot['schedule']['installments'] ?? [],
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($l) => [
                'id' => $l->id, 'kind' => $l->kind, 'description' => $l->description, 'amount' => (float) $l->amount, 'mandatory' => $l->mandatory,
                'category' => $l->item?->category?->name, 'added_at' => $l->created_at?->toIso8601String(),
            ])),
            'transactions' => $this->whenLoaded('transactions', fn () => TransactionResource::collection($this->transactions)),
            'adjustments' => $this->whenLoaded('adjustments', fn () => $this->adjustments->map(fn ($a) => [
                'id' => $a->uuid, 'kind' => $a->kind, 'amount' => (float) $a->amount, 'sponsor' => $a->sponsor, 'reason' => $a->reason,
                'status' => $a->status, 'requested_by' => $a->requester?->name, 'at' => $a->created_at->toIso8601String(),
            ])),
            $this->mergeWhen($this->extra !== null, fn () => $this->extra),
        ];
    }
}
