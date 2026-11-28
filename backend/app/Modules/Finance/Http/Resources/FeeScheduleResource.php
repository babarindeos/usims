<?php

namespace App\Modules\Finance\Http\Resources;

use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeeScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'version' => $this->version,
            'session' => $this->session ? ['id' => $this->session->id, 'name' => $this->session->name] : null,
            'status' => $this->status,
            'editable' => $this->isEditable(),
            'due_on' => $this->due_on?->toDateString(),
            'late_fee_amount' => (float) $this->late_fee_amount,
            'late_fee_after' => $this->late_fee_after?->toDateString(),
            'installments' => $this->installments ?? [],
            'notes' => $this->notes,
            'based_on' => $this->basedOn ? ['id' => $this->basedOn->uuid, 'version' => $this->basedOn->version] : null,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'retired_at' => $this->retired_at?->toIso8601String(),
            'retire_reason' => $this->retire_reason,
            'lines_count' => $this->whenCounted('lines'),
            'total_mandatory' => $this->whenLoaded('lines', fn () => (float) $this->lines->where('mandatory', true)->whereNull('conditions')->sum('amount')),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($l) => [
                'id' => $l->id, 'amount' => (float) $l->amount, 'mandatory' => $l->mandatory, 'conditions' => $l->conditions ?? (object) [],
                'item' => ['id' => $l->item->id, 'code' => $l->item->code, 'name' => $l->item->name, 'category' => $l->item->category?->name],
            ])),
            'workflow' => $this->when($this->relationLoaded('lines'), function () {
                $w = WorkflowInstance::where('subject_type', $this->resource->getMorphClass())->where('subject_id', $this->id)->with('currentStage')->latest('id')->first();

                return $w ? ['id' => $w->uuid, 'reference' => $w->reference, 'status' => $w->status, 'current_stage' => $w->currentStage?->name] : null;
            }),
        ];
    }
}
