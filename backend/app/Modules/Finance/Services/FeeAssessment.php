<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\FeeSchedule;
use App\Modules\Finance\Models\FeeScheduleLine;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Institution\Models\Setting;
use App\Modules\Registry\Models\Student;
use Illuminate\Support\Collection;

/**
 * Decides which lines of a fee schedule apply to a student. A line's conditions are lists of
 * programme codes, org-unit ids (a faculty matches every department under it), levels, admission
 * categories and study modes, plus residency (domestic, international) and entry (new, returning).
 * An empty or missing condition matches everyone.
 */
class FeeAssessment
{
    public const CONDITION_KEYS = ['programmes', 'org_units', 'levels', 'admission_categories', 'study_modes', 'residency', 'entry'];

    /** The facts about a student that conditions are tested against, kept on the invoice as its snapshot. */
    public function facts(Student $student, FeeSchedule $schedule): array
    {
        $student->loadMissing(['programme.orgUnit', 'category', 'person']);
        $unit = $student->programme->orgUnit;
        $ancestors = $unit ? array_map('intval', array_filter(explode('/', $unit->path))) : [];
        $home = Setting::where('key', 'home_nationality')->value('value') ?: 'Nigerian';
        $nationality = $student->person->nationality;

        return [
            'programme' => $student->programme->code,
            'org_units' => OrgUnit::whereIn('id', $ancestors)->pluck('uuid')->all(),
            'department' => $unit?->name,
            'level' => (int) $student->current_level,
            'admission_category' => $student->category?->code,
            'study_mode' => $student->study_mode,
            'residency' => ! $nationality || strcasecmp($nationality, $home) === 0 ? 'domestic' : 'international',
            'entry' => $student->admission_session_id === $schedule->academic_session_id ? 'new' : 'returning',
        ];
    }

    public function matches(?array $conditions, array $facts): bool
    {
        $c = $conditions ?? [];
        $in = fn (string $key, $value) => empty($c[$key]) || in_array($value, (array) $c[$key], false);

        return $in('programmes', $facts['programme'])
            && (empty($c['org_units']) || array_intersect((array) $c['org_units'], $facts['org_units']))
            && $in('levels', $facts['level'])
            && $in('admission_categories', $facts['admission_category'])
            && $in('study_modes', $facts['study_mode'])
            && (empty($c['residency']) || $c['residency'] === $facts['residency'])
            && (empty($c['entry']) || $c['entry'] === $facts['entry']);
    }

    /** @return Collection<int, FeeScheduleLine> */
    public function applicable(FeeSchedule $schedule, Student $student): Collection
    {
        $facts = $this->facts($student, $schedule);

        return $schedule->lines()->with('item.category')->get()->filter(fn ($line) => $this->matches($line->conditions, $facts))->values();
    }
}
