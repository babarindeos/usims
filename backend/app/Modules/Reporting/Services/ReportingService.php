<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Finance\Services\FinanceReportService;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Programmes\Models\Programme;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dashboards (PRD Part 20). Reporting is a read-only layer: it aggregates other modules' tables with
 * queries and never writes to them. Every figure is limited to the org units in which the user holds
 * `reports.view`, and each section also needs the owning module's view permission.
 */
class ReportingService
{
    public function __construct(private AccessService $access, private FinanceReportService $finance) {}

    /** Programme ids the user may report on, or null for every programme. */
    public function programmeScope(User $user, string $permission = 'reports.view'): ?Collection
    {
        if ($this->access->allowsGlobally($user, $permission)) {
            return null;
        }

        return $this->access->restrictToOrgUnits($user, $permission, Programme::query()->select('id'), 'org_unit_id')->pluck('id');
    }

    public function overview(User $user, ?AcademicSession $session): array
    {
        $programmes = $this->programmeScope($user);
        $global = $programmes === null;
        $sections = ['scope' => $global ? 'University-wide' : 'Your faculties and departments', 'session' => $session?->only(['id', 'name'])];
        $students = fn () => DB::table('students')->when(! $global, fn ($q) => $q->whereIn('students.programme_id', $programmes));

        if ($user->can('students.view')) {
            $sections['students'] = [
                'total' => $students()->count(),
                'active' => $students()->where('status', 'active')->count(),
                'new' => $session ? $students()->where('admission_session_id', $session->id)->count() : null,
                'graduated' => $students()->where('status', 'graduated')->count(),
                'by_status' => $this->count($students(), 'students.status'),
                'by_level' => $this->count($students()->whereNotIn('status', ['graduated', 'withdrawn', 'expelled', 'deceased']), 'students.current_level'),
                'by_programme' => $this->count($students()->join('programmes', 'programmes.id', '=', 'students.programme_id'), 'programmes.name'),
                'by_department' => $this->count($students()->join('programmes', 'programmes.id', '=', 'students.programme_id')->join('org_units as d', 'd.id', '=', 'programmes.org_unit_id'), 'd.name'),
                'by_faculty' => $this->count($students()->join('programmes', 'programmes.id', '=', 'students.programme_id')->join('org_units as d', 'd.id', '=', 'programmes.org_unit_id')
                    ->leftJoin('org_units as f', 'f.id', '=', 'd.parent_id'), "coalesce(f.name, 'Unassigned')"),
                'by_category' => $this->count($students()->leftJoin('admission_categories as c', 'c.id', '=', 'students.admission_category_id'), "coalesce(c.name, 'Not recorded')"),
            ];
        }

        if ($session && $user->can('admissions.view')) {
            $apps = fn () => DB::table('applications')->join('admission_exercises as e', 'e.id', '=', 'applications.admission_exercise_id')->where('e.academic_session_id', $session->id)
                ->when(! $global, fn ($q) => $q->join('exercise_programmes as ep', 'ep.id', '=', 'applications.exercise_programme_id')->whereIn('ep.programme_id', $programmes));
            $offers = fn () => DB::table('admission_offers')->join('applications', 'applications.id', '=', 'admission_offers.application_id')
                ->join('admission_exercises as e', 'e.id', '=', 'applications.admission_exercise_id')->where('e.academic_session_id', $session->id)
                ->when(! $global, fn ($q) => $q->whereIn('admission_offers.programme_id', $programmes));
            $sections['admissions'] = [
                'applications' => $apps()->where('applications.status', '!=', 'draft')->count(),
                'by_status' => $this->count($apps(), 'applications.status'),
                'offers' => $offers()->count(),
                'accepted' => $offers()->where('admission_offers.status', 'accepted')->count(),
                'matriculated' => $students()->where('admission_session_id', $session->id)->whereNotNull('matriculated_at')->count(),
            ];
        }

        if ($session && $user->can('registration.view')) {
            $regs = DB::table('course_registrations')->where('course_registrations.academic_session_id', $session->id)
                ->when(! $global, fn ($q) => $q->join('students', 'students.id', '=', 'course_registrations.student_id')->whereIn('students.programme_id', $programmes));
            $sections['registration'] = ['by_status' => $this->count($regs, 'course_registrations.status')];
        }

        if ($session && $user->can('results.view')) {
            $results = DB::table('student_results')->whereNull('superseded_at')->where('student_results.academic_session_id', $session->id)
                ->when(! $global, fn ($q) => $q->join('students', 'students.id', '=', 'student_results.student_id')->whereIn('students.programme_id', $programmes));
            $sheets = DB::table('result_sheets')->join('course_offerings as o', 'o.id', '=', 'result_sheets.course_offering_id')->join('semesters as s', 's.id', '=', 'o.semester_id')
                ->where('s.academic_session_id', $session->id)->when(! $global, fn ($q) => $q->whereIn('o.org_unit_id', $this->unitScope($user)));
            $graded = (clone $results)->whereNotNull('student_results.passed');
            $units = (float) (clone $graded)->sum('student_results.credit_units');
            $sections['results'] = [
                'sheets_by_status' => $this->count($sheets, 'result_sheets.status'),
                'grades' => $this->count(clone $results, 'student_results.grade'),
                'pass_rate' => ($n = (clone $graded)->count()) ? round((clone $graded)->where('student_results.passed', true)->count() / $n * 100, 1) : null,
                'mean_gpa' => $units ? round((float) (clone $graded)->sum(DB::raw('student_results.point * student_results.credit_units')) / $units, 2) : null,
            ];
        }

        if ($user->can('offerings.view') && $session) {
            $offerings = DB::table('course_offerings')->join('semesters as s', 's.id', '=', 'course_offerings.semester_id')->where('s.academic_session_id', $session->id)
                ->where('course_offerings.status', 'published')->when(! $global, fn ($q) => $q->whereIn('course_offerings.org_unit_id', $this->unitScope($user)));
            $staffed = (clone $offerings)->whereExists(fn ($q) => $q->from('course_offering_staff as a')->whereColumn('a.course_offering_id', 'course_offerings.id')->where('a.status', 'active'));
            $sections['planning'] = [
                'programmes' => Programme::when(! $global, fn ($q) => $q->whereIn('id', $programmes))->where('status', 'active')->count(),
                'courses' => DB::table('courses')->when(! $global, fn ($q) => $q->whereIn('org_unit_id', $this->unitScope($user)))->count(),
                'curricula_published' => DB::table('curriculum_versions')->where('status', 'published')->when(! $global, fn ($q) => $q->whereIn('programme_id', $programmes))->count(),
                'offerings' => (clone $offerings)->count(),
                'offerings_staffed' => $staffed->count(),
                'workload' => DB::table('course_offering_staff as a')->join('course_offerings as o', 'o.id', '=', 'a.course_offering_id')->join('semesters as s', 's.id', '=', 'o.semester_id')
                    ->join('courses as c', 'c.id', '=', 'o.course_id')->join('staff', 'staff.id', '=', 'a.staff_id')->join('persons as p', 'p.id', '=', 'staff.person_id')
                    ->where('s.academic_session_id', $session->id)->where('a.status', 'active')->when(! $global, fn ($q) => $q->whereIn('o.org_unit_id', $this->unitScope($user)))
                    ->groupBy('staff.staff_no', 'p.surname', 'p.first_name')->selectRaw("staff.staff_no, p.surname || ', ' || p.first_name as name, count(*) as courses, sum(c.credit_units) as units")
                    ->orderByDesc('units')->limit(10)->get(),
            ];
        }

        if ($user->can('staff.view')) {
            $staff = fn () => DB::table('staff')->when(! $global, fn ($q) => $q->whereIn('org_unit_id', $this->unitScope($user)));
            $sections['staff'] = ['total' => $staff()->where('employment_status', '!=', 'exited')->count(), 'by_category' => $this->count($staff()->where('employment_status', '!=', 'exited'), 'category'), 'by_status' => $this->count($staff(), 'employment_status')];
        }

        if ($user->can('graduation.view') && $session) {
            $cands = DB::table('graduation_candidates')->where('graduation_candidates.academic_session_id', $session->id)
                ->when(! $global, fn ($q) => $q->join('students', 'students.id', '=', 'graduation_candidates.student_id')->whereIn('students.programme_id', $programmes));
            $sections['graduation'] = [
                'candidates_by_status' => $this->count($cands, 'graduation_candidates.status'),
                'by_class' => $this->count(DB::table('degree_awards')->where('academic_session_id', $session->id)->when(! $global, fn ($q) => $q->whereIn('programme_id', $programmes)), "coalesce(degree_class, 'Unclassified')"),
            ];
        }

        if ($global && $user->can('finance.reports')) {
            $sections['finance'] = $this->finance->dashboard($session?->id);
        }

        return $sections;
    }

    /** Org unit ids within the user's reports.view scope (for tables keyed by org unit). */
    public function unitScope(User $user): Collection
    {
        return $this->access->restrictToOrgUnits($user, 'reports.view', OrgUnit::query()->select('id'), 'id')->pluck('id');
    }

    /** @return array<int, array{label: string, count: int}> */
    private function count(Builder $query, string $expression): array
    {
        return $query->groupByRaw($expression)->selectRaw("{$expression} as label, count(*) as count")->orderByRaw('count(*) desc')->get()
            ->map(fn ($r) => ['label' => (string) ($r->label ?? 'None'), 'count' => (int) $r->count])->all();
    }
}
