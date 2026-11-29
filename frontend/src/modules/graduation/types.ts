export type Check = { check: string; passed: boolean; detail: string }

export type Clearance = {
  id: number
  unit: string
  office: string | null
  status: 'pending' | 'cleared' | 'refused'
  remarks: string | null
  decided_at: string | null
  history?: { from: string | null; to: string; remarks: string | null; by: string | null; at: string }[]
}

export type Candidate = {
  id: string
  status: 'clearance' | 'cleared' | 'listed' | 'awarded' | 'withdrawn'
  cgpa: number | null
  degree_class: string | null
  units_earned: number
  student: { id: string; matric_no: string; name: string; programme: string }
  session: string
  list: { id: string; title: string; status: string } | null
  clearance: { cleared: number; refused: number; total: number }
  award: { award_no: string; certificate_no: string | null } | null
  withdrawn_reason: string | null
  eligibility?: Check[]
  clearances?: Clearance[]
}

export type Eligibility = { eligible: boolean; checks: Check[]; cgpa: number | null; degree_class: string | null; units_earned: number; candidate: Candidate | null }

export type GraduationList = {
  id: string
  title: string
  status: string
  session: { id: number; name: string }
  faculty: { id: string; name: string } | null
  award_date: string | null
  candidates: number | Candidate[] | null
  submitted_at: string | null
  approved_at: string | null
}

export type GraduationListDetail = Omit<GraduationList, 'candidates'> & {
  candidates: Candidate[]
  classes: Record<string, number>
  workflow: { id: string; reference: string; status: string; current_stage: string | null; actions: { action: string; stage: string | null; by: string | null; remarks: string | null; at: string }[] } | null
  can: { edit: boolean }
}

export type Award = {
  id: string
  award_no: string
  award: string
  programme: string
  degree_class: string | null
  cgpa: number | null
  awarded_on: string
  session: string
  certificate_no: string | null
  student: { id: string; matric_no: string; name: string }
}

export type ClearanceRow = Clearance & { instructions: string | null; candidate: { id: string; matric_no: string; name: string; programme: string; session: string } }

export type GraduationConfig = {
  schemes: { id: number; code: string; name: string; active: boolean; classes: { name: string; min_cgpa: number }[]; frozen: boolean }[]
  policies: { id: number; name: string; min_cgpa: number | null; min_semesters: number | null; require_fees_cleared: boolean; active: boolean; degree_class_scheme_id: number; programme: { id: string; code: string } | null }[]
  formats: { award: string; certificate: string; alumni: string }
  units: { id: number; code: string; name: string; target: 'fixed' | 'department' | 'faculty'; instructions: string | null; sort_order: number; active: boolean; org_unit: { id: string; name: string } | null }[]
}

export type Transcript = {
  id: string
  verification_code: string
  purpose: string | null
  recipient: string | null
  issued_at: string
  issued_by: string | null
  revoked_at: string | null
  revoked_reason: string | null
  snapshot?: {
    student: { name: string; matric_no: string; programme: string; department: string | null; faculty: string | null; status: string; date_of_birth: string | null }
    semesters: { session: string; semester: string; gpa: number | null; cgpa: number | null; courses: { code: string; title: string; units: number; total: number | null; grade: string | null; point: number | null }[] }[]
    cgpa: number | null
    units_earned: number
    units_attempted: number
    award: { award: string; programme: string; class: string | null; award_no: string; awarded_on: string } | null
  }
}

export const CANDIDATE_STATUSES = ['clearance', 'cleared', 'listed', 'awarded', 'withdrawn'] as const
