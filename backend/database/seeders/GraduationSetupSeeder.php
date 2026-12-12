<?php

namespace Database\Seeders;

use App\Modules\Graduation\Models\DegreeClassScheme;
use App\Modules\Graduation\Models\GraduationClearanceUnit;
use App\Modules\Graduation\Models\GraduationPolicy;
use App\Modules\Graduation\Services\GraduationService;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Workflow\Models\WorkflowDefinition;
use Illuminate\Database\Seeder;

/**
 * A starting degree classification, graduation policy, clearance by department and faculty, and the
 * graduating list approval chain. Institutions change all of it from Graduation configuration and the
 * workflow screens. Re-running never changes existing rows.
 */
class GraduationSetupSeeder extends Seeder
{
    public function run(): void
    {
        $scheme = DegreeClassScheme::firstOrCreate(['code' => 'FIVE_POINT_CLASSES'], ['name' => 'Classes on the five-point scale']);
        if (! $scheme->classes()->exists()) {
            foreach ([['First Class', 4.50], ['Second Class (Upper Division)', 3.50], ['Second Class (Lower Division)', 2.40], ['Third Class', 1.50], ['Pass', 1.00]] as $i => [$name, $min]) {
                $scheme->classes()->create(['name' => $name, 'min_cgpa' => $min, 'sort_order' => $i]);
            }
        }
        if (! GraduationPolicy::exists()) {
            GraduationPolicy::create(['name' => 'Default', 'degree_class_scheme_id' => $scheme->id, 'min_cgpa' => 1.00, 'require_fees_cleared' => true]);
        }
        foreach ([['DEPT', 'Department', 'department', 'Return departmental property and confirm the final-year project is submitted.'], ['FACULTY', 'Faculty', 'faculty', null]] as $i => [$code, $name, $target, $instructions]) {
            GraduationClearanceUnit::firstOrCreate(['code' => $code], ['name' => $name, 'target' => $target, 'instructions' => $instructions, 'sort_order' => $i]);
        }
        if (! WorkflowDefinition::where('process', GraduationService::PROCESS)->exists()) {
            $definition = WorkflowDefinition::create(['process' => GraduationService::PROCESS, 'code' => 'graduation_list_default', 'name' => 'Graduating list approval', 'status' => 'active']);
            foreach ([['faculty', 'Faculty board', 'graduation.endorse'], ['senate', 'Senate approval', 'graduation.approve']] as $i => [$code, $name, $permission]) {
                $definition->stages()->create(['sequence' => $i + 1, 'code' => $code, 'name' => $name, 'permission_code' => $permission, 'due_in_hours' => 336]);
            }
        }
        NotificationTemplate::firstOrCreate(['code' => 'graduation.awarded', 'channel' => 'in_app'], [
            'subject' => 'Congratulations, graduate',
            'body' => 'Senate has approved the award of {{ award }} in {{ programme }} ({{ class }}). Your award number is {{ award_no }}. Your alumni record is ready.',
        ]);
    }
}
