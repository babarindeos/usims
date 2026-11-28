<?php

namespace Database\Seeders;

use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Results\Models\AssessmentScheme;
use App\Modules\Results\Models\GradingScale;
use App\Modules\Results\Models\ResultPolicy;
use App\Modules\Results\Services\ResultService;
use App\Modules\Workflow\Models\WorkflowDefinition;
use Illuminate\Database\Seeder;

/**
 * A starting grading scale, assessment scheme, result policy and approval chains. All of it is
 * edited from Results configuration and the workflow screens; a scale or scheme that has graded
 * approved results is frozen and replaced by a new one. Re-running never changes existing rows.
 */
class ResultsSetupSeeder extends Seeder
{
    public function run(): void
    {
        $scale = GradingScale::firstOrCreate(['code' => 'FIVE_POINT'], ['name' => 'Five-point scale']);
        if (! $scale->bands()->exists()) {
            foreach ([['A', 70, 100, 5, true], ['B', 60, 69, 4, true], ['C', 50, 59, 3, true], ['D', 45, 49, 2, true], ['E', 40, 44, 1, true], ['F', 0, 39, 0, false]] as [$g, $min, $max, $pt, $pass]) {
                $scale->bands()->create(['grade' => $g, 'min_score' => $min, 'max_score' => $max, 'point' => $pt, 'passed' => $pass]);
            }
        }
        $scheme = AssessmentScheme::firstOrCreate(['code' => 'CA30_EXAM70'], ['name' => 'Continuous assessment 30, examination 70']);
        if (! $scheme->components()->exists()) {
            foreach ([['TEST', 'Test', 20], ['ASSIGNMENT', 'Assignment', 10], ['EXAM', 'Examination', 70]] as $i => [$code, $name, $max]) {
                $scheme->components()->create(['code' => $code, 'name' => $name, 'max_score' => $max, 'sort_order' => $i]);
            }
        }
        if (! ResultPolicy::exists()) {
            ResultPolicy::create(['name' => 'Default', 'grading_scale_id' => $scale->id, 'assessment_scheme_id' => $scheme->id, 'probation_below' => 1.5, 'withdrawal_below' => 1.0]);
        }

        $chains = [
            [ResultService::PROCESS, 'result_approval_default', 'Result approval', [
                ['hod', 'Head of Department review', 'results.review'], ['faculty', 'Faculty board', 'results.endorse'], ['senate', 'Senate approval', 'results.approve'],
            ]],
            [ResultService::AMENDMENT_PROCESS, 'result_amendment_default', 'Result amendment', [
                ['hod', 'Head of Department review', 'results.review'], ['senate', 'Senate approval', 'results.approve'],
            ]],
        ];
        foreach ($chains as [$process, $code, $name, $stages]) {
            if (WorkflowDefinition::where('process', $process)->exists()) {
                continue;
            }
            $definition = WorkflowDefinition::create(['process' => $process, 'code' => $code, 'name' => $name, 'status' => 'active']);
            foreach ($stages as $i => [$stageCode, $stageName, $permission]) {
                $definition->stages()->create(['sequence' => $i + 1, 'code' => $stageCode, 'name' => $stageName, 'permission_code' => $permission, 'due_in_hours' => 168]);
            }
        }

        foreach ([
            ['results.published', 'in_app', 'Result released', 'Your {{ course }} result for {{ session }}, {{ semester }} is now available.'],
            ['results.amended', 'in_app', 'Result amended', 'Your {{ course }} result for {{ session }}, {{ semester }} was amended after approval. Check your results.'],
        ] as [$code, $channel, $subject, $body]) {
            NotificationTemplate::firstOrCreate(['code' => $code, 'channel' => $channel], ['subject' => $subject, 'body' => $body]);
        }
    }
}
