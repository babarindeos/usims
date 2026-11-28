import { useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, Spinner, StatusBadge, TextField } from '../../design-system'
import { api, qs } from '../../lib/api'
import type { Paginated, Programme } from '../../lib/types'
import { useMutate } from '../../lib/useMutate'
import { LEVELS } from '../academic/shared'
import { Field } from '../finance/ui'
import { Checklist, HistoryCard } from './MyCoursesPage'
import { CATEGORIES, FEE_REQUIREMENTS, type Policy, type Registration, type RegistrationRow } from './types'

export function RegistrationsPage() {
  const [params] = useSearchParams()
  const [filters, setFilters] = useState({ q: '', status: '', level: '', change: params.get('change') ?? '' })
  const [page, setPage] = useState(1)
  const rows = useQuery({ queryKey: ['registrations', filters, page], queryFn: () => api<Paginated<RegistrationRow>>(`/registrations${qs({ ...filters, page })}`) })
  const set = (k: string, v: string) => { setFilters({ ...filters, [k]: v }); setPage(1) }
  return (
    <>
      <PageHeader title="Course registrations" description="Registrations of students in your departments. Approvals happen in your approval queue, stage by stage." actions={<Link className="text-sm font-medium text-brand" to="/approvals">Open approvals</Link>} />
      <Card>
        {filters.change && <p className="mb-3 text-sm">Showing the registration for one add/drop request. <button className="text-brand" onClick={() => set('change', '')}>Show all</button></p>}
        <div className="mb-3 grid gap-3 sm:grid-cols-3">
          <TextField label="Search" placeholder="Matric no or name" value={filters.q} onChange={e => set('q', e.target.value)} />
          <SelectField label="Status" value={filters.status} onChange={e => set('status', e.target.value)}>
            <option value="">Any</option>{['draft', 'in_review', 'returned', 'approved', 'rejected'].map(s => <option key={s} value={s}>{s.replace('_', ' ')}</option>)}
          </SelectField>
          <SelectField label="Level" value={filters.level} onChange={e => set('level', e.target.value)}>
            <option value="">Any</option>{LEVELS.map(l => <option key={l} value={l}>{l}</option>)}
          </SelectField>
        </div>
        <DataTable rows={rows.data?.data} loading={rows.isLoading} rowKey={r => r.id} empty="No registrations match." columns={[
          { key: 'm', header: 'Student', render: r => <Link className="text-brand" to={`/registrations/${r.id}`}>{r.student.name}<span className="block font-mono text-xs text-muted">{r.student.matric_no}</span></Link> },
          { key: 'p', header: 'Programme', render: r => `${r.student.programme}, ${r.level}` },
          { key: 's', header: 'Semester', render: r => `${r.session}, ${r.semester}` },
          { key: 'u', header: 'Units', render: r => r.units, className: 'tabular-nums' },
          { key: 'd', header: 'Submitted', render: r => formatDate(r.submitted_at) },
          { key: 'st', header: 'Status', render: r => <StatusBadge status={r.status} /> },
        ]} />
        {rows.data?.meta && rows.data.meta.last_page > 1 && (
          <div className="mt-3 flex items-center gap-2 text-sm">
            <Button variant="ghost" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
            <span>Page {page} of {rows.data.meta.last_page} ({rows.data.meta.total})</span>
            <Button variant="ghost" disabled={page >= rows.data.meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
          </div>
        )}
      </Card>
    </>
  )
}

export function RegistrationDetailPage() {
  const { id } = useParams()
  const { can } = useAuth()
  const key = ['registration', id!]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: Registration }>(`/registrations/${id}`).then(r => r.data) })
  const [reason, setReason] = useState('')
  const exception = useMutate<{ reason: string }>('POST', `/registrations/${id}/exception`, [key])
  const r = q.data
  if (!r) return q.error ? <ErrorNotice error={q.error} /> : <Spinner />
  return (
    <>
      <PageHeader title={`${r.student.name}, ${r.session} ${r.semester.name}`} description={`${r.student.matric_no} · ${r.student.programme} · ${r.level} level`} actions={<StatusBadge status={r.status} />} />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Card title="Courses">
            <DataTable rows={r.items} rowKey={i => i.id} columns={[
              { key: 'c', header: 'Course', render: i => <span className={i.status === 'dropped' ? 'text-muted line-through' : ''}><span className="font-mono text-xs">{i.code}</span> {i.title}</span> },
              { key: 'u', header: 'Units', render: i => i.units },
              { key: 'k', header: 'Type', render: i => CATEGORIES[i.category] ?? i.category },
              { key: 'g', header: 'Group', render: i => i.offering.group },
              { key: 's', header: 'Status', render: i => <StatusBadge status={i.status} /> },
            ]} />
            <p className="mt-3 flex justify-between border-t border-line pt-2 text-sm font-medium"><span>Total credit units</span><span>{r.units}</span></p>
          </Card>
          {r.history && r.history.length > 0 && <HistoryCard reg={r} />}
        </div>
        <div className="space-y-6">
          <Card title="Summary">
            <dl className="space-y-3">
              <Field label="Credit load">{r.min_units ?? 0} to {r.max_units ?? 'any'} units{r.exception_reason && <span className="block text-xs text-muted">Exception: {r.exception_reason}</span>}</Field>
              <Field label="Submitted">{formatDate(r.submitted_at, true)}</Field>
              <Field label="Approved">{formatDate(r.approved_at, true)}</Field>
              {r.workflow && <Field label="Approval"><Link className="text-brand" to={`/approvals/${r.workflow.id}`}>{r.workflow.reference}</Link> <StatusBadge status={r.workflow.status} />{r.workflow.current_stage && <span className="block text-xs text-muted">At: {r.workflow.current_stage}</span>}</Field>}
            </dl>
            <Link className="mt-3 inline-block text-sm font-medium text-brand" to={`/registration/form/${r.id}`}>Registration form</Link>
          </Card>
          <Card title="Eligibility now"><Checklist checks={r.eligibility ?? []} /></Card>
          {can('registration.override') && ['draft', 'returned', 'in_review'].includes(r.status) && (
            <Card title="Credit-load exception">
              <p className="mb-2 text-sm text-muted">Lets this student register outside the credit limits for this semester. The reason is kept on the record.</p>
              <TextField label="Reason" value={reason} onChange={e => setReason(e.target.value)} />
              <ErrorNotice error={exception.error} />
              <Button className="mt-2" busy={exception.isPending} disabled={!reason.trim()} onClick={() => exception.mutate({ reason }, { onSuccess: () => setReason('') })}>Grant exception</Button>
            </Card>
          )}
        </div>
      </div>
    </>
  )
}

type PolicyForm = { name: string; programme_id: string; level: string; min_units: string; max_units: string; fee_requirement: Policy['fee_requirement']; prerequisite_basis: Policy['prerequisite_basis']; require_curriculum: boolean; include_outstanding: boolean; active: boolean }
const blank: PolicyForm = { name: '', programme_id: '', level: '', min_units: '', max_units: '', fee_requirement: 'first_installment', prerequisite_basis: 'passed', require_curriculum: true, include_outstanding: true, active: true }

/** Credit limits and the fee condition, per programme and level; the most specific active policy applies. */
export function RegistrationPoliciesPage() {
  const { can } = useAuth()
  const q = useQuery({ queryKey: ['registration-policies'], queryFn: () => api<{ data: Policy[] }>('/registration-policies').then(r => r.data) })
  const programmes = useQuery({ queryKey: ['programmes', ''], queryFn: () => api<{ data: Programme[] }>('/programmes').then(r => r.data), enabled: can('registration.configure') })
  const [editing, setEditing] = useState<Policy | null>(null)
  const [form, setForm] = useState<PolicyForm>(blank)
  const save = useMutate<Record<string, unknown>>(editing ? 'PATCH' : 'POST', editing ? `/registration-policies/${editing.id}` : '/registration-policies', [['registration-policies']])
  const edit = (p: Policy | null) => {
    setEditing(p)
    setForm(p ? { name: p.name, programme_id: p.programme?.id ?? '', level: p.level ? String(p.level) : '', min_units: p.min_units?.toString() ?? '', max_units: p.max_units?.toString() ?? '', fee_requirement: p.fee_requirement, prerequisite_basis: p.prerequisite_basis ?? 'passed', require_curriculum: p.require_curriculum, include_outstanding: p.include_outstanding, active: p.active } : blank)
  }
  const num = (v: string) => (v === '' ? null : Number(v))
  const submit = () => save.mutate({ ...form, programme_id: form.programme_id || null, level: num(form.level), min_units: num(form.min_units), max_units: num(form.max_units) }, { onSuccess: () => edit(null) })

  return (
    <>
      <PageHeader title="Registration policies" description="When no policy sets credit limits, the limits on the student's curriculum version apply. The most specific active policy (programme and level, then programme, then level, then the default) is used." />
      <Card className="mb-6">
        <DataTable rows={q.data} loading={q.isLoading} rowKey={p => p.id} columns={[
          { key: 'n', header: 'Policy', render: p => <>{p.name}<span className="block text-xs text-muted">{p.programme?.code ?? 'All programmes'}, {p.level ? `${p.level} level` : 'all levels'}</span></> },
          { key: 'l', header: 'Credit limits', render: p => (p.min_units === null && p.max_units === null ? 'From curriculum' : `${p.min_units ?? 0} to ${p.max_units ?? 'any'}`) },
          { key: 'f', header: 'Fee condition', render: p => FEE_REQUIREMENTS[p.fee_requirement] },
          { key: 'o', header: 'Carry-overs', render: p => (p.include_outstanding ? 'Offered' : 'Not offered') },
          { key: 's', header: 'Status', render: p => <StatusBadge status={p.active ? 'active' : 'inactive'} /> },
          { key: 'e', header: '', render: p => can('registration.configure') && <Button variant="ghost" onClick={() => edit(p)}>Edit</Button> },
        ]} />
      </Card>
      {can('registration.configure') && (
        <Card title={editing ? `Edit ${editing.name}` : 'New policy'}>
          <div className="grid gap-3 sm:grid-cols-3">
            <TextField label="Name" value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} />
            <SelectField label="Programme" value={form.programme_id} onChange={e => setForm({ ...form, programme_id: e.target.value })}>
              <option value="">All programmes</option>{programmes.data?.map(p => <option key={p.id} value={p.id}>{p.code} {p.name}</option>)}
            </SelectField>
            <SelectField label="Level" value={form.level} onChange={e => setForm({ ...form, level: e.target.value })}>
              <option value="">All levels</option>{LEVELS.map(l => <option key={l} value={l}>{l}</option>)}
            </SelectField>
            <TextField label="Minimum units" type="number" min={0} value={form.min_units} onChange={e => setForm({ ...form, min_units: e.target.value })} hint="Blank uses the curriculum" />
            <TextField label="Maximum units" type="number" min={1} value={form.max_units} onChange={e => setForm({ ...form, max_units: e.target.value })} hint="Blank uses the curriculum" />
            <SelectField label="Fee condition" value={form.fee_requirement} onChange={e => setForm({ ...form, fee_requirement: e.target.value as Policy['fee_requirement'] })}>
              {Object.entries(FEE_REQUIREMENTS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </SelectField>
            <SelectField label="Prerequisites are met when the course was" value={form.prerequisite_basis} onChange={e => setForm({ ...form, prerequisite_basis: e.target.value as Policy['prerequisite_basis'] })}>
              <option value="passed">Passed (approved result)</option><option value="registered">Registered in an earlier semester</option>
            </SelectField>
          </div>
          <div className="mt-3 flex flex-wrap gap-4 text-sm">
            <label className="flex items-center gap-2"><input type="checkbox" checked={form.require_curriculum} onChange={e => setForm({ ...form, require_curriculum: e.target.checked })} />Require a published curriculum</label>
            <label className="flex items-center gap-2"><input type="checkbox" checked={form.include_outstanding} onChange={e => setForm({ ...form, include_outstanding: e.target.checked })} />Offer outstanding lower-level courses</label>
            <label className="flex items-center gap-2"><input type="checkbox" checked={form.active} onChange={e => setForm({ ...form, active: e.target.checked })} />Active</label>
          </div>
          <ErrorNotice error={save.error} />
          <div className="mt-3 flex gap-2">
            <Button busy={save.isPending} disabled={!form.name.trim()} onClick={submit}>{editing ? 'Save policy' : 'Create policy'}</Button>
            {editing && <Button variant="ghost" onClick={() => edit(null)}>Cancel</Button>}
          </div>
        </Card>
      )}
    </>
  )
}
