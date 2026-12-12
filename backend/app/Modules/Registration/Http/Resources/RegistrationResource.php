<?php

namespace App\Modules\Registration\Http\Resources;

use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegistrationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $student = $this->student;

        return [
            'id' => $this->uuid,
            'status' => $this->status,
            'level' => $this->level,
            'semester' => ['id' => $this->semester->id, 'name' => $this->semester->name, 'sequence' => $this->semester->sequence],
            'session' => $this->session->name,
            'student' => [
                'id' => $student->uuid, 'matric_no' => $student->matric_no, 'name' => $student->person->fullName(),
                'programme' => $student->programme->name, 'programme_code' => $student->programme->code, 'department' => $student->programme->orgUnit?->name,
            ],
            'units' => (int) $this->items->where('status', '!=', 'dropped')->sum('credit_units'),
            'min_units' => $this->min_units, 'max_units' => $this->max_units,
            'exception_reason' => $this->exception_reason,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'items' => $this->items->sortBy(fn ($i) => [$i->status === 'dropped' ? 1 : 0, $i->course->code])->values()->map(fn ($i) => [
                'id' => $i->id, 'code' => $i->course->code, 'title' => $i->course->title, 'units' => $i->credit_units, 'category' => $i->category,
                'status' => $i->status, 'offering' => ['id' => $i->offering->uuid, 'group' => $i->offering->group_code],
                'registered_at' => $i->registered_at?->toIso8601String(), 'dropped_at' => $i->dropped_at?->toIso8601String(), 'via_change' => $i->added_by_change_id !== null,
            ]),
            'changes' => $this->whenLoaded('changes', fn () => $this->changes->sortByDesc('id')->values()->map(fn ($c) => [
                'id' => $c->uuid, 'status' => $c->status, 'reason' => $c->reason, 'add_count' => count($c->add_offering_ids), 'drop_count' => count($c->drop_item_ids),
                'requested_at' => $c->created_at->toIso8601String(), 'applied_at' => $c->applied_at?->toIso8601String(),
            ])),
            'history' => $this->whenLoaded('history', fn () => $this->history->map(fn ($h) => [
                'action' => $h->action, 'detail' => $h->detail, 'by' => $h->user?->name, 'at' => $h->created_at->toIso8601String(),
            ])),
            'workflow' => $this->when($this->relationLoaded('history'), function () {
                $w = WorkflowInstance::where('subject_type', $this->resource->getMorphClass())->where('subject_id', $this->id)->with('currentStage')->latest('id')->first();

                return $w ? ['id' => $w->uuid, 'reference' => $w->reference, 'status' => $w->status, 'current_stage' => $w->currentStage?->name] : null;
            }),
        ];
    }
}
