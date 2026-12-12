<?php

namespace Database\Seeders;

use App\Modules\Staff\Services\HrService;
use App\Modules\Workflow\Models\WorkflowDefinition;
use Illuminate\Database\Seeder;

/** Employment events are approved by the HR manager by default; institutions add stages or conditions by event type. */
class HrSetupSeeder extends Seeder
{
    public function run(): void
    {
        if (WorkflowDefinition::where('process', HrService::PROCESS)->exists()) {
            return;
        }
        $definition = WorkflowDefinition::create(['process' => HrService::PROCESS, 'code' => 'staff_event_default', 'name' => 'Employment event approval', 'status' => 'active']);
        $definition->stages()->create(['sequence' => 1, 'code' => 'hr_manager', 'name' => 'HR manager approval', 'permission_code' => 'staff.approve_events', 'due_in_hours' => 72]);
    }
}
