<?php

namespace Database\Seeders;

use App\Modules\Registration\Models\RegistrationPolicy;
use App\Modules\Registration\Services\RegistrationService;
use App\Modules\Workflow\Models\WorkflowDefinition;
use Illuminate\Database\Seeder;

/**
 * Starting registration rules and approval chains. Institutions edit both afterwards: the policy on
 * the registration settings screen, the chains in workflow definitions (a definition with conditions
 * on programme, level or department wins over the default; one with no stages approves at once).
 */
class RegistrationSetupSeeder extends Seeder
{
    public function run(): void
    {
        if (! RegistrationPolicy::exists()) {
            // Limits left empty fall back to each curriculum version's semester limits.
            RegistrationPolicy::create(['name' => 'Default', 'fee_requirement' => 'first_installment', 'require_curriculum' => true, 'include_outstanding' => true]);
        }

        $chains = [
            [RegistrationService::PROCESS, 'course_registration_default', 'Course registration approval', [
                ['adviser', 'Course adviser review', 'registration.advise'], ['hod', 'Head of Department approval', 'registration.approve'],
            ]],
            [RegistrationService::CHANGE_PROCESS, 'registration_change_default', 'Add/drop approval', [
                ['adviser', 'Course adviser review', 'registration.advise'],
            ]],
        ];
        foreach ($chains as [$process, $code, $name, $stages]) {
            if (WorkflowDefinition::where('process', $process)->exists()) {
                continue;
            }
            $definition = WorkflowDefinition::create(['process' => $process, 'code' => $code, 'name' => $name, 'status' => 'active']);
            foreach ($stages as $i => [$stageCode, $stageName, $permission]) {
                $definition->stages()->create(['sequence' => $i + 1, 'code' => $stageCode, 'name' => $stageName, 'permission_code' => $permission, 'due_in_hours' => 72]);
            }
        }
    }
}
