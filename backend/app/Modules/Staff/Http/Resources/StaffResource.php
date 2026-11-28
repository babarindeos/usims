<?php

namespace App\Modules\Staff\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'staff_no' => $this->staff_no,
            'person' => $this->person ? ['id' => $this->person->uuid, 'full_name' => $this->person->fullName(), 'person_no' => $this->person->person_no] : null,
            'department' => $this->orgUnit ? ['id' => $this->orgUnit->uuid, 'code' => $this->orgUnit->code, 'name' => $this->orgUnit->name] : null,
            'category' => $this->category,
            'rank' => $this->rank,
            'institutional_email' => $this->institutional_email,
            'employment_status' => $this->employment_status,
            'source' => $this->source,
            'appointment_no' => $this->appointment_no, 'appointment_date' => $this->appointment_date?->toDateString(),
            'employment_type' => $this->employment_type, 'cadre' => $this->cadre, 'grade_level' => $this->grade_level, 'step' => $this->step, 'position' => $this->position,
            'confirmed_on' => $this->confirmed_on?->toDateString(), 'exited_on' => $this->exited_on?->toDateString(), 'exit_reason' => $this->exit_reason,
            'reporting_officer' => $this->whenLoaded('reportingOfficer', fn () => $this->reportingOfficer ? ['id' => $this->reportingOfficer->uuid, 'staff_no' => $this->reportingOfficer->staff_no, 'name' => $this->reportingOfficer->person?->fullName()] : null),
            'qualifications' => $this->whenLoaded('qualifications', fn () => $this->qualifications->map(fn ($q) => $q->only(['id', 'kind', 'title', 'institution', 'field', 'year']))->values()),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn ($e) => [
                'id' => $e->uuid, 'type' => $e->type, 'effective_on' => $e->effective_on->toDateString(), 'details' => $e->details, 'before' => $e->before,
                'reason' => $e->reason, 'status' => $e->status, 'recorded_by' => $e->recorder?->name, 'applied_at' => $e->applied_at?->toIso8601String(),
            ])->values()),
            'can_record_events' => $request->user()?->can('staff.events', $this->resource) ?? false,
            'can_manage' => $request->user()?->can('staff.manage', $this->resource) ?? false,
        ];
    }
}
