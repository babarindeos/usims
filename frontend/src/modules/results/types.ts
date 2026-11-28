export type Remark = 'absent' | 'incomplete'

export type ResultEntry = {
  student_id: string
  matric_no: string
  name: string
  scores: Record<string, number>
  remark: Remark | null
  total: number | null
  grade: string | null
  point: number | null
  passed: boolean | null
}

export type Band = { grade: string; min_score: number; max_score: number; point: number; passed: boolean; remark?: string | null }

export type ResultSheet = {
  id: string
  status: 'draft' | 'in_review' | 'returned' | 'approved' | 'published'
  offering: { id: string; code: string; title: string; units: number; group: string; department: string | null; session: string; semester: string }
  scheme: { name: string; components: { code: string; name: string; max: number }[] }
  scale: { name: string; bands: Band[] }
  entries: ResultEntry[]
  distribution: Record<string, number>
  submitted: { by: string | null; at: string } | null
  approved_at: string | null
  published_at: string | null
  workflow: { id: string; reference: string; status: string; current_stage: string | null; actions: { action: string; stage: string | null; by: string | null; remarks: string | null; at: string }[] } | null
  can: { enter: boolean; publish: boolean }
}

export type SheetRow = {
  id: string
  status: ResultSheet['status']
  students: number
  offering_id: string
  code: string
  title: string
  group: string
  department: string | null
  session: string
  semester: string
  submitted_at: string | null
  approved_at: string | null
  published_at: string | null
}

export type TeachingRow = {
  offering_id: string
  code: string
  title: string
  group: string
  units: number
  role: string
  session: string
  semester: string
  can_enter: boolean
  sheet: { id: string; status: ResultSheet['status'] } | null
}

export type CourseResult = {
  id: string
  code: string
  title: string
  units: number
  level: number
  scores: Record<string, number> | null
  total: number | null
  grade: string | null
  point: number | null
  passed: boolean | null
  remark: Remark | null
  version: number
  published: boolean
}

export type Amendment = {
  id: string
  status: string
  reason: string
  course: string
  from: { scores: Record<string, number> | null; total: number | null; grade: string | null; remark: Remark | null }
  to: { scores: Record<string, number> | null; remark: Remark | null }
  requested_at: string
  applied_at: string | null
  workflow: { id: string; reference: string; status: string } | null
  student?: { id: string; matric_no: string; name: string }
  requested_by?: string | null
}

export type AcademicSummary = {
  student: { id: string; matric_no: string; name: string; programme: string; level: number; status: string }
  semesters: { session: string; semester: string; semester_id: number; courses: CourseResult[]; units_attempted: number; units_earned: number; gpa: number | null; cgpa: number | null }[]
  cgpa: number | null
  units_attempted: number
  units_earned: number
  failed: { code: string; title: string }[]
  outstanding: { code: string; title: string; level: number }[]
  standing: { status: string; label: string }
  graduation: { eligible: boolean; reasons: string[]; units_required?: number; units_earned?: number }
  amendments?: Amendment[]
  components?: Record<string, { code: string; name: string; max: number }[]>
  history?: { code: string; version: number; total: number | null; grade: string | null; superseded_at: string }[]
}

export type ResultsConfig = {
  scales: { id: number; code: string; name: string; active: boolean; bands: Band[]; frozen: boolean }[]
  schemes: { id: number; code: string; name: string; active: boolean; components: { code: string; name: string; max_score: number }[]; frozen: boolean }[]
  policies: { id: number; name: string; probation_below: number | null; withdrawal_below: number | null; active: boolean; grading_scale_id: number; assessment_scheme_id: number; programme: { id: string; code: string } | null }[]
}

export const SHEET_STATUSES = ['draft', 'in_review', 'returned', 'approved', 'published'] as const
