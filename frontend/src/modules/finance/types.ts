// Shapes returned by the Finance API (/fee-*, /invoices, /payments, /my/*).

export type FeeCategory = { id: number; code: string; name: string; active: boolean }
export type FeeItem = { id: number; code: string; name: string; description: string | null; active: boolean; category: { code: string; name: string } | null }
export type Gateway = { code: string; name: string; enabled: boolean; online: boolean; configured: boolean; webhook_url: string | null; unreconciled: number }
export type PayOption = { code: string; name: string; online: boolean }

export type Conditions = {
  programmes?: string[]; org_units?: string[]; levels?: number[]; admission_categories?: string[]; study_modes?: string[]
  residency?: 'domestic' | 'international'; entry?: 'new' | 'returning'
}
export type Installment = { label: string; percent: number }
export type ScheduleLine = { id: number; amount: number; mandatory: boolean; conditions: Conditions; item: { id: number; code: string; name: string; category: string | null } }
export type FeeSchedule = {
  id: string; name: string; version: number; session: { id: number; name: string } | null; status: string; editable: boolean
  due_on: string | null; late_fee_amount: number; late_fee_after: string | null; installments: Installment[]; notes: string | null
  based_on: { id: string; version: number } | null; approved_at: string | null; retired_at: string | null; retire_reason: string | null
  lines_count?: number; total_mandatory?: number; lines?: ScheduleLine[]
  workflow?: { id: string; reference: string; status: string; current_stage: string | null } | null
}

export type InvoiceLine = { id: number; kind: string; description: string; amount: number; mandatory: boolean; category: string | null; added_at: string | null }
export type Receipt = { id: string; receipt_no: string; issued_at: string }
export type Transaction = {
  id: string; reference: string; gateway: string; gateway_reference: string | null; amount: number; amount_received: number | null; refunded_amount: number
  currency: string; status: string; paid_on: string | null; paid_at: string | null; verified_at: string | null; verified_via: string | null; verified_by: string | null
  remarks: string | null; reconciliation_status: string; created_at: string; evidence: { name: string; url: string } | null; receipt: Receipt | null
  invoice?: { id: string; invoice_no: string; description: string; purpose: string }
  payer?: { name: string; person_no: string }
  events?: { type: string; result: string; signature_valid: boolean | null; at: string }[]
  refunds?: { id: string; amount: number; reason: string; status: string; processed_reference: string | null }[]
}
export type Adjustment = { id: string; kind: string; amount: number; sponsor: string | null; reason: string; status: string; requested_by: string | null; at: string }
export type Invoice = {
  id: string; invoice_no: string; purpose: string; description: string
  payer: { name: string; person_no: string; email: string | null } | null
  student: { id: string; matric_no: string | null; programme: string | null; level: number } | null
  session: string | null; currency: string; total: number; amount_paid: number; balance: number; status: string; due_on: string | null
  issued_at: string; cancelled_at: string | null; cancel_reason: string | null; installments: Installment[]
  lines?: InvoiceLine[]; transactions?: Transaction[]; adjustments?: Adjustment[]
  minimum_payment?: number; gateways?: PayOption[]; accepts_bank?: boolean
}
export type StatementEntry = { id: number; date: string; type: string; description: string; invoice_no: string | null; debit: number; credit: number; balance: number }

export type Requestable = { id: string; name: string; session: string; due_on: string | null; installments: Installment[]; lines: { id: number; item: string; category: string | null; amount: number; mandatory: boolean }[] }
export type MyFinance = {
  student: { matric_no: string; programme: string; level: number } | null
  invoices: Invoice[]; requestable: Requestable[]; statement: StatementEntry[]; gateways: PayOption[]; bank_instructions: string | null
}

export type RefundRow = {
  id: string; amount: number; reason: string; status: string; requested_by: string | null; created_at: string; approved_at: string | null
  processed_at: string | null; processed_reference: string | null; payment: { id: string; reference: string; gateway: string; amount: number }; payer: string; invoice_no: string
}
export type ReconRun = { id: string; gateway: string; file_name: string; uploaded_by: string | null; created_at: string; rows_total: number; matched: number; discrepancies: number }
export type ReconLine = { reference: string; amount: number; paid_on: string | null; outcome: string; detail: string | null; payment: { id: string; reference: string } | null }

export type Breakdown = { label: string; amount: number | string; count: number }
export type Dashboard = {
  invoices: { count: number; amount: number }; outstanding: { count: number; amount: number }; collections: { count: number; amount: number }
  pending: { count: number; amount: number }; failed: { count: number }; refunds: { count: number; amount: number }
  by_purpose: Breakdown[]; by_gateway: Breakdown[]; by_session: Breakdown[]; by_programme: Breakdown[]; by_faculty: Breakdown[]
  by_category: { label: string; invoiced: number | string }[]
}

export const PURPOSES: Record<string, string> = { school_fees: 'School fees', application_fee: 'Application fee', acceptance_fee: 'Acceptance fee', other: 'Other charge' }
export const GATEWAYS: Record<string, string> = { bank: 'Bank', paystack: 'Paystack', remita: 'Remita' }
