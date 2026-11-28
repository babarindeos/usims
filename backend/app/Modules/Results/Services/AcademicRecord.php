<?php

namespace App\Modules\Results\Services;

use App\Modules\Curriculum\Models\CurriculumCourse;
use App\Modules\Registry\Models\Student;
use App\Modules\Results\Models\StudentResult;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Academic performance computed from the current versions of results (PRD 13.5). GPA weights
 * grade points by credit units; every attempt counts towards CGPA; results marked incomplete are
 * left out until amended. Standing thresholds come from the result policy.
 */
class AcademicRecord
{
    public const COMPULSORY = ['core', 'general_studies', 'required_elective'];

    public function __construct(private ResultsConfig $config) {}

    public function results(Student $student, bool $publishedOnly = true): Collection
    {
        return StudentResult::with(['course', 'session', 'semester'])->current()->where('student_id', $student->id)
            ->when($publishedOnly, fn ($q) => $q->published())
            ->join('academic_sessions', 'academic_sessions.id', '=', 'student_results.academic_session_id')
            ->join('semesters', 'semesters.id', '=', 'student_results.semester_id')
            ->orderBy('academic_sessions.starts_on')->orderBy('semesters.sequence')->orderBy('student_results.id')
            ->select('student_results.*')->get();
    }

    public function passedCourseIds(Student $student): Collection
    {
        return StudentResult::current()->published()->where('student_id', $student->id)->where('passed', true)->pluck('course_id')->unique()->values();
    }

    /** Courses whose latest graded attempt was failed and that have never been passed. */
    public function failedCourseIds(Student $student): Collection
    {
        $passed = $this->passedCourseIds($student)->flip();

        return StudentResult::current()->published()->where('student_id', $student->id)->where('passed', false)
            ->pluck('course_id')->unique()->reject(fn ($id) => $passed->has($id))->values();
    }

    public function summary(Student $student, bool $publishedOnly = true): array
    {
        $results = $this->results($student, $publishedOnly);
        $semesters = [];
        $cumPoints = 0.0;
        $cumUnits = 0;
        foreach ($results->groupBy('semester_id') as $rows) {
            $first = $rows->first();
            $graded = $rows->whereNotNull('passed');
            $units = (int) $graded->sum('credit_units');
            $points = (float) $graded->sum(fn ($r) => $r->point * $r->credit_units);
            $cumPoints += $points;
            $cumUnits += $units;
            $semesters[] = [
                'session' => $first->session->name, 'semester' => $first->semester->name, 'semester_id' => $first->semester_id,
                'courses' => $rows->map(fn (StudentResult $r) => [
                    'id' => $r->uuid, 'code' => $r->course->code, 'title' => $r->course->title, 'units' => $r->credit_units, 'level' => $r->level,
                    'scores' => $r->scores, 'total' => $r->total, 'grade' => $r->grade, 'point' => $r->point, 'passed' => $r->passed, 'remark' => $r->remark, 'version' => $r->version,
                    'published' => $r->published_at !== null,
                ])->values()->all(),
                'units_attempted' => $units, 'units_earned' => (int) $graded->where('passed', true)->sum('credit_units'),
                'gpa' => $units ? round($points / $units, 2) : null,
                'cgpa' => $cumUnits ? round($cumPoints / $cumUnits, 2) : null,
            ];
        }
        $cgpa = $cumUnits ? round($cumPoints / $cumUnits, 2) : null;
        $passed = $results->where('passed', true)->pluck('course_id')->unique()->flip();
        $failed = $results->where('passed', false)->pluck('course_id')->unique()->reject(fn ($id) => $passed->has($id));
        $outstanding = $this->outstanding($student, $results, $passed, (int) $student->current_level);

        return [
            'semesters' => $semesters,
            'cgpa' => $cgpa,
            'units_attempted' => $cumUnits,
            'units_earned' => (int) $results->where('passed', true)->unique('course_id')->sum('credit_units'),
            'failed' => $results->whereIn('course_id', $failed)->unique('course_id')->map(fn ($r) => ['code' => $r->course->code, 'title' => $r->course->title])->values()->all(),
            'outstanding' => $outstanding->map(fn ($c) => ['code' => $c->course->code, 'title' => $c->course->title, 'level' => $c->level])->values()->all(),
            'standing' => $this->standing($student, $cgpa),
            'graduation' => $this->graduation($student, $results, $passed),
        ];
    }

    /** Compulsory curriculum courses due by the student's level (or failed) and not yet passed. */
    private function outstanding(Student $student, Collection $results, Collection $passed, int $level): Collection
    {
        if (! $student->curriculum_version_id) {
            return collect();
        }
        $attempted = $results->pluck('course_id')->flip();

        return CurriculumCourse::with('course')->where('curriculum_version_id', $student->curriculum_version_id)->whereIn('category', self::COMPULSORY)
            ->where('level', '<=', $level)->orderBy('level')->get()
            ->filter(fn ($c) => ! $passed->has($c->course_id) && ($attempted->has($c->course_id) || $c->level < $level));
    }

    /** @return array{status: string, label: string} */
    private function standing(Student $student, ?float $cgpa): array
    {
        if ($cgpa === null) {
            return ['status' => 'none', 'label' => 'No results yet'];
        }
        try {
            $policy = $this->config->policyFor($student->programme_id);
        } catch (ValidationException) {
            return ['status' => 'unknown', 'label' => 'No result policy configured'];
        }

        return match (true) {
            $policy->withdrawal_below !== null && $cgpa < $policy->withdrawal_below => ['status' => 'withdrawal', 'label' => "Below {$policy->withdrawal_below}: advised to withdraw"],
            $policy->probation_below !== null && $cgpa < $policy->probation_below => ['status' => 'probation', 'label' => "Below {$policy->probation_below}: on probation"],
            default => ['status' => 'good', 'label' => 'Good standing'],
        };
    }

    /** Whether every compulsory course is passed and the curriculum's credit requirement is met. */
    private function graduation(Student $student, Collection $results, Collection $passed): array
    {
        $student->loadMissing('curriculum');
        $curriculum = $student->curriculum;
        if (! $curriculum) {
            return ['eligible' => false, 'reasons' => ['No curriculum version is assigned.']];
        }
        $earned = (int) $results->where('passed', true)->unique('course_id')->sum('credit_units');
        $missing = CurriculumCourse::with('course')->where('curriculum_version_id', $curriculum->id)->whereIn('category', self::COMPULSORY)->get()
            ->reject(fn ($c) => $passed->has($c->course_id));
        $reasons = [];
        if ($earned < (int) $curriculum->required_credit_units) {
            $reasons[] = "Earned {$earned} of {$curriculum->required_credit_units} required credit units.";
        }
        if ($missing->isNotEmpty()) {
            $reasons[] = $missing->count().' compulsory course(s) not passed: '.$missing->take(8)->map(fn ($c) => $c->course->code)->join(', ').($missing->count() > 8 ? ', ...' : '').'.';
        }

        return ['eligible' => ! $reasons, 'reasons' => $reasons, 'units_required' => (int) $curriculum->required_credit_units, 'units_earned' => $earned];
    }
}
