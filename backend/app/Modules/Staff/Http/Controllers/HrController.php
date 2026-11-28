<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffEvent;
use App\Modules\Staff\Models\StaffQualification;
use App\Modules\Staff\Services\HrService;
use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Qualifications and employment events (PRD 15.2, 15.5). */
class HrController extends Controller
{
    public function __construct(private HrService $hr, private AccessService $access) {}

    public function addQualification(Request $request, Staff $staff): JsonResponse
    {
        Gate::authorize('staff.manage', $staff);
        $data = $request->validate([
            'kind' => ['required', Rule::in(StaffQualification::KINDS)], 'title' => ['required', 'string', 'max:255'],
            'institution' => ['nullable', 'string', 'max:255'], 'field' => ['nullable', 'string', 'max:255'], 'year' => ['nullable', 'integer', 'between:1940,2100'],
        ]);
        $q = $staff->qualifications()->create($data);

        return response()->json(['data' => $q->only(['id', 'kind', 'title', 'institution', 'field', 'year'])], 201);
    }

    public function removeQualification(Staff $staff, int $qualification): Response
    {
        Gate::authorize('staff.manage', $staff);
        $staff->qualifications()->findOrFail($qualification)->delete();

        return response()->noContent();
    }

    public function recordEvent(Request $request, Staff $staff): JsonResponse
    {
        Gate::authorize('staff.events', $staff);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(StaffEvent::TYPES))], 'effective_on' => ['required', 'date'],
            'details' => ['sometimes', 'array'], 'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        $event = $this->hr->record($staff->load('orgUnit'), $data['type'], $data['effective_on'], $data['details'] ?? [], $data['reason'], $request->user());

        return response()->json(['data' => $this->event($event->load(['staff.person', 'recorder']))], 201);
    }

    public function events(Request $request): JsonResponse
    {
        Gate::authorize('staff.view');
        $query = StaffEvent::with(['staff.person', 'staff.orgUnit', 'recorder'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->query('id'), fn ($q, $id) => $q->where('uuid', $id));
        if (! $this->access->allowsGlobally($request->user(), 'staff.view')) {
            $query->whereIn('staff_id', $this->access->restrictToOrgUnits($request->user(), 'staff.view', Staff::query()->select('staff.id'), 'staff.org_unit_id'));
        }
        $page = $query->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn ($e) => $this->event($e)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    private function event(StaffEvent $e): array
    {
        $workflow = WorkflowInstance::where('subject_type', $e->getMorphClass())->where('subject_id', $e->id)->with('currentStage')->latest('id')->first();

        return [
            'id' => $e->uuid, 'type' => $e->type, 'effective_on' => $e->effective_on->toDateString(), 'details' => $e->details, 'before' => $e->before, 'reason' => $e->reason,
            'status' => $e->status, 'recorded_by' => $e->recorder?->name, 'recorded_at' => $e->created_at->toIso8601String(), 'applied_at' => $e->applied_at?->toIso8601String(),
            'staff' => ['id' => $e->staff->uuid, 'staff_no' => $e->staff->staff_no, 'name' => $e->staff->person?->fullName(), 'department' => $e->staff->orgUnit?->name, 'status' => $e->staff->employment_status],
            'workflow' => $workflow ? ['id' => $workflow->uuid, 'reference' => $workflow->reference, 'status' => $workflow->status, 'current_stage' => $workflow->currentStage?->name] : null,
        ];
    }
}
