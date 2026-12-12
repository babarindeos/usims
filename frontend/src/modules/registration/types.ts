export type Check = { check: string; passed: boolean; detail: string }

export type CatalogueRow = {
  course_id: number
  code: string
  title: string
  units: number
  level: number
  category: 'core' | 'elective' | 'required_elective' | 'general_studies' | 'outstanding'
  elective_group: { code: string; name: string; min_units: number | null; max_units: number | null } | null
  corequisites: { course_id: number; code: string }[]
  offering: { id: string; group: string; capacity: number | null; taken: number } | null
  available: boolean
  reason: string | null
  compulsory: boolean
}

export type RegistrationItem = {
  id: number
  code: string
  title: string
  units: number
  category: string
  status: 'selected' | 'registered' | 'dropped'
  offering: { id: string; group: string }
  registered_at: string | null
  dropped_at: string | null
  via_change: boolean
}

export type Registration = {
  id: string
  status: 'draft' | 'in_review' | 'returned' | 'approved' | 'rejected'
  level: number
  semester: { id: number; name: string; sequence: number }
  session: string
  student: { id: string; matric_no: string; name: string; programme: string; programme_code: string; department: string | null }
  units: number
  min_units: number | null
  max_units: number | null
  exception_reason: string | null
  submitted_at: string | null
  approved_at: string | null
  items: RegistrationItem[]
  changes?: { id: string; status: string; reason: string; add_count: number; drop_count: number; requested_at: string; applied_at: string | null }[]
  history?: { action: string; detail: Record<string, unknown> | null; by: string | null; at: string }[]
  workflow?: { id: string; reference: string; status: string; current_stage: string | null } | null
  eligibility?: Check[]
}

export type MyRegistration = {
  student: { matric_no: string; name: string; programme: string; level: number; status: string }
  semester: null | {
    id: number; name: string; session: string
    registration_opens_on: string | null; registration_closes_on: string | null
    add_drop_opens_on: string | null; add_drop_closes_on: string | null
  }
  semesters: { id: number; name: string }[]
  eligibility?: Check[]
  limits?: { min: number | null; max: number | null }
  catalogue?: CatalogueRow[]
  registration?: Registration | null
}

export type RegistrationRow = {
  id: string; status: string; level: number; units: number; semester: string; session: string
  student: { matric_no: string; name: string; programme: string }
  submitted_at: string | null; approved_at: string | null
}

export type RegistrationForm = {
  id: string; status: string
  student: { name: string; matric_no: string; gender: string | null; email: string | null; phone: string | null; programme: string; department: string | null; faculty: string | null; level: number }
  session: string; semester: string
  courses: { code: string; title: string; units: number; category: string; status: string }[]
  total_units: number
  approvals: { stage: string | null; by: string | null; at: string }[]
  submitted_at: string | null; approved_at: string | null
}

export type Policy = {
  id: number; name: string; level: number | null; min_units: number | null; max_units: number | null
  fee_requirement: 'none' | 'first_installment' | 'full'; prerequisite_basis: 'passed' | 'registered'; require_curriculum: boolean; include_outstanding: boolean; active: boolean
  programme: { id: string; code: string } | null
}

export const CATEGORIES: Record<string, string> = {
  core: 'Core', elective: 'Elective', required_elective: 'Required elective', general_studies: 'General studies', outstanding: 'Outstanding (carry-over)',
}

export const FEE_REQUIREMENTS: Record<Policy['fee_requirement'], string> = {
  none: 'No fee condition', first_installment: 'First instalment of school fees paid', full: 'School fees paid in full',
}
