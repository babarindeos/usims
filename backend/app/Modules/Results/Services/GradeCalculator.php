<?php

namespace App\Modules\Results\Services;

use App\Modules\Results\Models\AssessmentScheme;
use App\Modules\Results\Models\GradingScale;
use Illuminate\Validation\ValidationException;

/**
 * Turns component scores into a total, grade and grade point using the configured scheme and scale.
 * Remarks: "absent" grades the scores entered so far (missing components count as zero);
 * "incomplete" records grade I, which is excluded from GPA until amended.
 */
class GradeCalculator
{
    public const REMARKS = ['absent', 'incomplete'];

    /** @return array{scores: ?array, remark: ?string, total: ?float, grade: ?string, point: ?float, passed: ?bool} */
    public function grade(AssessmentScheme $scheme, GradingScale $scale, ?array $scores, ?string $remark, string $field = 'scores'): array
    {
        $scheme->loadMissing('components');
        $scale->loadMissing('bands');
        $clean = [];
        foreach ($scores ?? [] as $code => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $component = $scheme->components->firstWhere('code', $code)
                ?? throw ValidationException::withMessages([$field => "Unknown assessment component {$code}."]);
            if (! is_numeric($value) || $value < 0 || $value > $component->max_score) {
                throw ValidationException::withMessages([$field => "{$component->name} must be between 0 and {$component->max_score}."]);
            }
            $clean[$code] = round((float) $value, 2);
        }
        if ($remark === 'incomplete') {
            return ['scores' => $clean ?: null, 'remark' => $remark, 'total' => null, 'grade' => 'I', 'point' => 0.0, 'passed' => null];
        }
        $complete = $scheme->components->every(fn ($c) => array_key_exists($c->code, $clean));
        if (! $complete && $remark !== 'absent') {
            return ['scores' => $clean ?: null, 'remark' => $remark, 'total' => null, 'grade' => null, 'point' => null, 'passed' => null];
        }
        $total = round(array_sum($clean), 2);
        $band = $scale->bandFor($total) ?? throw ValidationException::withMessages([$field => "No grade in {$scale->name} covers a total of {$total}."]);

        return ['scores' => $clean, 'remark' => $remark, 'total' => $total, 'grade' => $band->grade, 'point' => (float) $band->point, 'passed' => $band->passed];
    }
}
