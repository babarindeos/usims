<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The exportable reports (PRD 20.6). Each names the permission of the module it reads, its filters
 * and its columns; rows are limited to the user's reports.view scope. Read-only queries.
 */
class ReportCatalogue
{
    public function __construct(private ReportingService $reporting) {}

    /** @return array<string, array{title: string, description: string, permission: string, filters: string[], columns: array<string, string>}> */
    public function definitions(): array
    {
        return [
            'students' => ['title' => 'Students', 'description' => 'Student records with programme, department, faculty, level and status.', 'permission' => 'students.view',
                'filters' => ['q', 'session', 'faculty', 'department', 'programme', 'level', 'status'],
                'columns' => ['matric_no' => 'Matric no', 'name' => 'Name', 'programme' => 'Programme', 'department' => 'Department', 'faculty' => 'Faculty', 'level' => 'Level', 'status' => 'Status', 'category' => 'Admission category', 'admission_session' => 'Admitted', 'email' => 'Email']],
            'registrations' => ['title' => 'Course registrations', 'description' => 'One row per student per semester with units and approval status.', 'permission' => 'registration.view',
                'filters' => ['q', 'session', 'faculty', 'department', 'programme', 'level', 'status'],
                'columns' => ['matric_no' => 'Matric no', 'name' => 'Name', 'programme' => 'Programme', 'session' => 'Session', 'semester' => 'Semester', 'level' => 'Level', 'units' => 'Units', 'status' => 'Status', 'approved_at' => 'Approved']],
            'course-results' => ['title' => 'Course results', 'description' => 'Each course result sheet with students graded, passes, failures and approval status.', 'permission' => 'results.view',
                'filters' => ['q', 'session', 'faculty', 'department', 'status'],
                'columns' => ['code' => 'Course', 'title' => 'Title', 'department' => 'Department', 'session' => 'Session', 'semester' => 'Semester', 'students' => 'Students', 'passed' => 'Passed', 'failed' => 'Failed', 'status' => 'Status']],
            'graduands' => ['title' => 'Degree awards', 'description' => 'Awards approved by senate, with class of degree and certificate.', 'permission' => 'graduation.view',
                'filters' => ['q', 'session', 'faculty', 'department', 'programme'],
                'columns' => ['award_no' => 'Award no', 'matric_no' => 'Matric no', 'name' => 'Name', 'award' => 'Award', 'programme' => 'Programme', 'degree_class' => 'Class', 'cgpa' => 'CGPA', 'awarded_on' => 'Awarded on', 'certificate_no' => 'Certificate no']],
            'alumni' => ['title' => 'Alumni', 'description' => 'Graduates who keep a relationship with the university. Contact details only where they consented.', 'permission' => 'alumni.view',
                'filters' => ['q', 'session', 'faculty', 'department', 'programme'],
                'columns' => ['alumni_no' => 'Alumni no', 'name' => 'Name', 'programme' => 'Programme', 'session' => 'Graduated', 'degree_class' => 'Class', 'employer' => 'Employer', 'occupation' => 'Occupation', 'member' => 'Association member', 'email' => 'Email']],
            'staff' => ['title' => 'Staff', 'description' => 'Staff with unit, category, rank, grade level and employment status.', 'permission' => 'staff.view',
                'filters' => ['q', 'faculty', 'department', 'status'],
                'columns' => ['staff_no' => 'Staff no', 'name' => 'Name', 'unit' => 'Unit', 'category' => 'Category', 'rank' => 'Rank', 'grade_level' => 'Grade level', 'status' => 'Status', 'appointment_date' => 'Appointed']],
            'invoices' => ['title' => 'Invoices and balances', 'description' => 'Invoices with amounts paid and outstanding.', 'permission' => 'finance.reports',
                'filters' => ['q', 'session', 'faculty', 'department', 'programme', 'status'],
                'columns' => ['invoice_no' => 'Invoice', 'matric_no' => 'Matric no', 'name' => 'Name', 'programme' => 'Programme', 'session' => 'Session', 'purpose' => 'Purpose', 'total' => 'Total', 'paid' => 'Paid', 'balance' => 'Balance', 'status' => 'Status']],
        ];
    }

    /** The report query, filtered and scoped, selecting the report's columns. */
    public function query(string $key, array $f, User $user): Builder
    {
        $programmes = $this->reporting->programmeScope($user);
        $like = fn (string ...$cols) => fn (Builder $q) => $q->where(function ($w) use ($cols, $f) {
            foreach ($cols as $c) {
                $w->orWhere($c, 'ilike', '%'.$f['q'].'%');
            }
        });
        $person = "p.surname || ', ' || p.first_name";
        // Joins students to programme, department and faculty, filtered and scoped; used by most reports.
        $academic = function (Builder $q, string $studentCol) use ($f, $programmes) {
            $q->join('students as st', 'st.id', '=', $studentCol)->join('persons as p', 'p.id', '=', 'st.person_id')->join('programmes as pr', 'pr.id', '=', 'st.programme_id')
                ->join('org_units as d', 'd.id', '=', 'pr.org_unit_id')->leftJoin('org_units as fa', 'fa.id', '=', 'd.parent_id')
                ->when($programmes !== null, fn ($w) => $w->whereIn('st.programme_id', $programmes))
                ->when($f['programme'] ?? null, fn ($w, $v) => $w->where('pr.uuid', $v))
                ->when($f['department'] ?? null, fn ($w, $v) => $w->where('d.uuid', $v))
                ->when($f['faculty'] ?? null, fn ($w, $v) => $w->where('fa.uuid', $v));
        };

        return match ($key) {
            'students' => tap(DB::table('students as s0'), fn ($q) => $academic($q, 's0.id'))
                ->leftJoin('admission_categories as c', 'c.id', '=', 'st.admission_category_id')->leftJoin('academic_sessions as a', 'a.id', '=', 'st.admission_session_id')
                ->when($f['q'] ?? null, $like('st.matric_no', 'p.surname', 'p.first_name'))
                ->when($f['session'] ?? null, fn ($q, $v) => $q->where('st.admission_session_id', (int) $v))
                ->when($f['level'] ?? null, fn ($q, $v) => $q->where('st.current_level', (int) $v))
                ->when($f['status'] ?? null, fn ($q, $v) => $q->where('st.status', $v))
                ->orderBy('st.matric_no')
                ->selectRaw("st.matric_no, {$person} as name, pr.name as programme, d.name as department, fa.name as faculty, st.current_level as level, st.status, c.name as category, a.name as admission_session, p.email"),
            'registrations' => tap(DB::table('course_registrations as r'), fn ($q) => $academic($q, 'r.student_id'))
                ->join('semesters as sm', 'sm.id', '=', 'r.semester_id')->join('academic_sessions as a', 'a.id', '=', 'r.academic_session_id')
                ->when($f['q'] ?? null, $like('st.matric_no', 'p.surname', 'p.first_name'))
                ->when($f['session'] ?? null, fn ($q, $v) => $q->where('r.academic_session_id', (int) $v))
                ->when($f['level'] ?? null, fn ($q, $v) => $q->where('r.level', (int) $v))
                ->when($f['status'] ?? null, fn ($q, $v) => $q->where('r.status', $v))
                ->orderBy('a.starts_on')->orderBy('sm.sequence')->orderBy('st.matric_no')
                ->selectRaw("st.matric_no, {$person} as name, pr.name as programme, a.name as session, sm.name as semester, r.level,
                    (select coalesce(sum(i.credit_units), 0) from course_registration_items i where i.course_registration_id = r.id and i.status <> 'dropped') as units, r.status, r.approved_at"),
            'course-results' => DB::table('result_sheets as rs')->join('course_offerings as o', 'o.id', '=', 'rs.course_offering_id')->join('courses as co', 'co.id', '=', 'o.course_id')
                ->join('org_units as d', 'd.id', '=', 'o.org_unit_id')->leftJoin('org_units as fa', 'fa.id', '=', 'd.parent_id')
                ->join('semesters as sm', 'sm.id', '=', 'o.semester_id')->join('academic_sessions as a', 'a.id', '=', 'sm.academic_session_id')
                ->when($programmes !== null, fn ($q) => $q->whereIn('o.org_unit_id', $this->reporting->unitScope($user)))
                ->when($f['q'] ?? null, $like('co.code', 'co.title'))
                ->when($f['session'] ?? null, fn ($q, $v) => $q->where('a.id', (int) $v))
                ->when($f['department'] ?? null, fn ($q, $v) => $q->where('d.uuid', $v))
                ->when($f['faculty'] ?? null, fn ($q, $v) => $q->where('fa.uuid', $v))
                ->when($f['status'] ?? null, fn ($q, $v) => $q->where('rs.status', $v))
                ->orderBy('a.starts_on')->orderBy('co.code')
                ->selectRaw('co.code, co.title, d.name as department, a.name as session, sm.name as semester,
                    (select count(*) from result_entries e where e.result_sheet_id = rs.id) as students,
                    (select count(*) from result_entries e where e.result_sheet_id = rs.id and e.passed) as passed,
                    (select count(*) from result_entries e where e.result_sheet_id = rs.id and e.passed = false) as failed, rs.status'),
            'graduands' => tap(DB::table('degree_awards as w'), fn ($q) => $academic($q, 'w.student_id'))
                ->when($f['q'] ?? null, $like('w.award_no', 'st.matric_no', 'p.surname'))
                ->when($f['session'] ?? null, fn ($q, $v) => $q->where('w.academic_session_id', (int) $v))
                ->orderBy('w.award_no')
                ->selectRaw("w.award_no, st.matric_no, {$person} as name, w.award, w.programme_name as programme, w.degree_class, w.cgpa, w.awarded_on, w.certificate_no"),
            'alumni' => tap(DB::table('alumni as al'), fn ($q) => $academic($q, 'al.student_id'))->join('academic_sessions as a', 'a.id', '=', 'al.graduation_session_id')
                ->when($f['q'] ?? null, $like('al.alumni_no', 'p.surname', 'p.first_name', 'al.employer'))
                ->when($f['session'] ?? null, fn ($q, $v) => $q->where('al.graduation_session_id', (int) $v))
                ->orderBy('al.alumni_no')
                ->selectRaw("al.alumni_no, {$person} as name, pr.name as programme, a.name as session, al.degree_class, al.employer, al.occupation,
                    case when al.association_member then 'Yes' else 'No' end as member, case when al.consents_to_contact then al.email end as email"),
            'staff' => DB::table('staff as sf')->join('persons as p', 'p.id', '=', 'sf.person_id')->join('org_units as d', 'd.id', '=', 'sf.org_unit_id')->leftJoin('org_units as fa', 'fa.id', '=', 'd.parent_id')
                ->when($programmes !== null, fn ($q) => $q->whereIn('sf.org_unit_id', $this->reporting->unitScope($user)))
                ->when($f['q'] ?? null, $like('sf.staff_no', 'p.surname', 'p.first_name'))
                ->when($f['department'] ?? null, fn ($q, $v) => $q->where('d.uuid', $v))
                ->when($f['faculty'] ?? null, fn ($q, $v) => $q->where('fa.uuid', $v))
                ->when($f['status'] ?? null, fn ($q, $v) => $q->where('sf.employment_status', $v))
                ->orderBy('sf.staff_no')
                ->selectRaw("sf.staff_no, {$person} as name, d.name as unit, sf.category, sf.rank, sf.grade_level, sf.employment_status as status, sf.appointment_date"),
            'invoices' => tap(DB::table('invoices as iv'), fn ($q) => $academic($q, 'iv.student_id'))->leftJoin('academic_sessions as a', 'a.id', '=', 'iv.academic_session_id')
                ->when($f['q'] ?? null, $like('iv.invoice_no', 'st.matric_no', 'p.surname'))
                ->when($f['session'] ?? null, fn ($q, $v) => $q->where('iv.academic_session_id', (int) $v))
                ->when($f['status'] ?? null, fn ($q, $v) => $q->where('iv.status', $v))
                ->orderBy('iv.invoice_no')
                ->selectRaw("iv.invoice_no, st.matric_no, {$person} as name, pr.name as programme, a.name as session, iv.purpose, iv.total, iv.amount_paid as paid, iv.total - iv.amount_paid as balance, iv.status"),
        };
    }
}
