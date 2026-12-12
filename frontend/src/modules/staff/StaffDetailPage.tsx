import { useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, Spinner, StatusBadge, TextAreaField, TextField } from '../../design-system'
import { api, ApiError, qs } from '../../lib/api'
import type { Paginated, StaffEvent, StaffMember } from '../../lib/types'
import { useMutate } from '../../lib/useMutate'
import { label } from '../academic/shared'

const EVENT_TYPES = ['confirmation', 'promotion', 'transfer', 'deployment', 'secondment', 'leave', 'resumption', 'training', 'discipline', 'suspension', 'reinstatement', 'retirement', 'resignation', 'termination', 'death_in_service', 'other_exit']
const LEAVE_TYPES = ['annual', 'sick', 'maternity', 'paternity', 'study', 'sabbatical', 'casual', 'other']
const EMPLOYMENT_TYPES = ['permanent', 'contract', 'temporary', 'visiting', 'part_time']

/** The staff master record with employment details, qualifications and the employment history (PRD 15.2, 15.5). */
export function StaffDetailPage() {
  const { id } = useParams()
  const key = ['staff-member', id!]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: StaffMember }>(`/staff/${id}`).then(r => r.data) })
  const s = q.data
  if (!s) return q.error ? <ErrorNotice error={q.error} /> : <Spinner />
  return (
    <>
      <PageHeader title={s.person?.full_name ?? s.staff_no} description={`${s.staff_no} · ${s.department?.name ?? ''} · ${label(s.category)}`} actions={<><StatusBadge status={s.employment_status} /><Link className="text-sm text-brand" to="/staff">All staff</Link></>} />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <EmploymentCard staff={s} />
          <EventsCard staff={s} />
        </div>
        <div className="space-y-6">
          {s.can_record_events && s.employment_status !== 'exited' && <RecordEvent staff={s} />}
          <QualificationsCard staff={s} />
        </div>
      </div>
    </>
  )
}

function EmploymentCard({ staff: s }: { staff: StaffMember }) {
  const [editing, setEditing] = useState(false)
  const [f, setF] = useState({ rank: s.rank ?? '', grade_level: s.grade_level ?? '', step: s.step?.toString() ?? '', position: s.position ?? '', cadre: s.cadre ?? '', appointment_no: s.appointment_no ?? '', appointment_date: s.appointment_date ?? '', employment_type: s.employment_type ?? 'permanent', institutional_email: s.institutional_email ?? '' })
  const save = useMutate<Record<string, unknown>>('PATCH', `/staff/${s.id}`, [['staff-member', s.id], ['staff']])
  const err = save.error instanceof ApiError ? save.error : null
  const rows: [string, React.ReactNode][] = [
    ['Rank', s.rank], ['Grade level', s.grade_level ? `${s.grade_level}${s.step ? `, step ${s.step}` : ''}` : null], ['Position', s.position], ['Cadre', s.cadre],
    ['Employment type', s.employment_type && label(s.employment_type)], ['Appointment', s.appointment_no ? `${s.appointment_no}, ${formatDate(s.appointment_date)}` : formatDate(s.appointment_date)],
    ['Confirmed', formatDate(s.confirmed_on)], ['Institutional email', s.institutional_email], ['Reporting officer', s.reporting_officer?.name],
    ['Exit', s.exited_on ? `${label(s.exit_reason ?? 'exit')}, ${formatDate(s.exited_on)}` : null],
  ]
  return (
    <Card title="Employment" actions={s.can_manage && <Button variant="ghost" onClick={() => setEditing(!editing)}>{editing ? 'Close' : 'Edit details'}</Button>}>
      {!editing ? (
        <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
          {rows.map(([k, v]) => <div key={k}><dt className="text-xs font-medium uppercase tracking-wide text-muted">{k}</dt><dd className="text-sm">{v || '—'}</dd></div>)}
        </dl>
      ) : (
        <>
          <p className="mb-3 text-sm text-muted">Corrections only. Promotions, transfers, leave and exits are recorded as employment events so they are approved and kept in the history.</p>
          <div className="grid gap-3 sm:grid-cols-3">
            <TextField label="Position" value={f.position} onChange={e => setF({ ...f, position: e.target.value })} />
            <TextField label="Cadre" value={f.cadre} onChange={e => setF({ ...f, cadre: e.target.value })} />
            <SelectField label="Employment type" value={f.employment_type} onChange={e => setF({ ...f, employment_type: e.target.value })}>{EMPLOYMENT_TYPES.map(t => <option key={t} value={t}>{label(t)}</option>)}</SelectField>
            <TextField label="Appointment number" value={f.appointment_no} onChange={e => setF({ ...f, appointment_no: e.target.value })} error={err?.fieldError('appointment_no')} />
            <TextField label="Appointment date" type="date" value={f.appointment_date} onChange={e => setF({ ...f, appointment_date: e.target.value })} />
            <TextField label="Institutional email" type="email" value={f.institutional_email} onChange={e => setF({ ...f, institutional_email: e.target.value })} error={err?.fieldError('institutional_email')} />
          </div>
          <ErrorNotice error={save.error} />
          <Button className="mt-3" busy={save.isPending} onClick={() => save.mutate({ ...f, step: f.step ? Number(f.step) : null, appointment_date: f.appointment_date || null, appointment_no: f.appointment_no || null, institutional_email: f.institutional_email || null, reason: 'Record correction' }, { onSuccess: () => setEditing(false) })}>Save</Button>
        </>
      )}
    </Card>
  )
}

function eventSummary(e: StaffEvent): string {
  const d = e.details ?? {}
  switch (e.type) {
    case 'promotion': return `To ${d.rank}${d.grade_level ? `, ${d.grade_level}` : ''}${e.before?.rank ? ` (was ${e.before.rank})` : ''}`
    case 'transfer': case 'deployment': return `To ${d.org_unit}${d.position ? ` as ${d.position}` : ''}`
    case 'leave': return `${label(String(d.leave_type))} leave${d.ends_on ? ` until ${formatDate(String(d.ends_on))}` : ''}`
    case 'secondment': return `To ${d.organisation}${d.ends_on ? ` until ${formatDate(String(d.ends_on))}` : ''}`
    case 'training': return String(d.title ?? '')
    case 'discipline': return String(d.action ?? '')
    default: return ''
  }
}

function EventsCard({ staff }: { staff: StaffMember }) {
  return (
    <Card title="Employment history">
      <DataTable rows={staff.events ?? []} rowKey={e => e.id} empty="No employment events recorded yet." columns={[
        { key: 'd', header: 'Effective', render: e => formatDate(e.effective_on) },
        { key: 't', header: 'Event', render: e => <><span className="font-medium">{label(e.type)}</span><span className="block text-xs text-muted">{eventSummary(e)}</span></> },
        { key: 'r', header: 'Reason', render: e => <span className="text-sm">{e.reason}<span className="block text-xs text-muted">Recorded by {e.recorded_by}</span></span> },
        { key: 's', header: 'Status', render: e => <StatusBadge status={e.status} /> },
      ]} />
    </Card>
  )
}

function RecordEvent({ staff }: { staff: StaffMember }) {
  const [type, setType] = useState('promotion')
  const [form, setForm] = useState({ effective_on: '', reason: '' })
  const [details, setDetails] = useState<Record<string, string>>({})
  const units = useQuery({ queryKey: ['org-units'], queryFn: () => api<{ data: { id: string; name: string }[] }>('/org-units').then(r => r.data), enabled: ['transfer', 'deployment'].includes(type) })
  const record = useMutate<Record<string, unknown>>('POST', `/staff/${staff.id}/events`, [['staff-member', staff.id], ['staff-events']])
  const err = record.error instanceof ApiError ? record.error : null
  const d = (k: string) => details[k] ?? ''
  const setD = (k: string, v: string) => setDetails({ ...details, [k]: v })
  const field = (k: string, text: string, props: Record<string, unknown> = {}) => <TextField key={k} label={text} value={d(k)} onChange={e => setD(k, e.target.value)} error={err?.fieldError(`${k}`)} {...props} />
  return (
    <Card title="Record an employment event">
      <div className="space-y-3">
        <SelectField label="Event" value={type} onChange={e => { setType(e.target.value); setDetails({}) }}>{EVENT_TYPES.map(t => <option key={t} value={t}>{label(t)}</option>)}</SelectField>
        <TextField label="Effective date" type="date" value={form.effective_on} onChange={e => setForm({ ...form, effective_on: e.target.value })} error={err?.fieldError('effective_on')} />
        {type === 'promotion' && <>{field('rank', 'New rank')}{field('grade_level', 'Grade level')}{field('step', 'Step', { type: 'number', min: 1 })}</>}
        {['transfer', 'deployment'].includes(type) && (
          <>
            <SelectField label="To unit" value={d('org_unit_id')} onChange={e => setD('org_unit_id', e.target.value)} error={err?.fieldError('org_unit_id')}>
              <option value="">Choose…</option>{units.data?.map(u => <option key={u.id} value={u.id}>{u.name}</option>)}
            </SelectField>
            {field('position', 'Position')}
          </>
        )}
        {type === 'leave' && (
          <>
            <SelectField label="Leave type" value={d('leave_type')} onChange={e => setD('leave_type', e.target.value)} error={err?.fieldError('leave_type')}>
              <option value="">Choose…</option>{LEAVE_TYPES.map(t => <option key={t} value={t}>{label(t)}</option>)}
            </SelectField>
            {field('ends_on', 'Ends on', { type: 'date' })}
          </>
        )}
        {type === 'secondment' && <>{field('organisation', 'Organisation')}{field('ends_on', 'Ends on', { type: 'date' })}</>}
        {type === 'training' && <>{field('title', 'Training')}{field('provider', 'Provider')}</>}
        {type === 'discipline' && field('action', 'Action taken')}
        <TextAreaField label="Reason" value={form.reason} onChange={e => setForm({ ...form, reason: e.target.value })} error={err?.fieldError('reason')} />
        <ErrorNotice error={err && (err.fieldError('type') ? new Error(err.fieldError('type')) : null)} />
        <Button busy={record.isPending} disabled={!form.effective_on || !form.reason.trim()} onClick={() => record.mutate({ type, ...form, details: Object.fromEntries(Object.entries(details).filter(([, v]) => v !== '').map(([k, v]) => [k, k === 'step' ? Number(v) : v])) }, { onSuccess: () => { setForm({ effective_on: '', reason: '' }); setDetails({}) } })}>Send for approval</Button>
        <p className="text-xs text-muted">The event takes effect on the staff record once it is approved.</p>
      </div>
    </Card>
  )
}

function QualificationsCard({ staff }: { staff: StaffMember }) {
  const [f, setF] = useState({ kind: 'qualification', title: '', institution: '', field: '', year: '' })
  const add = useMutate<Record<string, unknown>>('POST', `/staff/${staff.id}/qualifications`, [['staff-member', staff.id]])
  const remove = useMutate<number>('DELETE', n => `/staff/${staff.id}/qualifications/${n}`, [['staff-member', staff.id]])
  return (
    <Card title="Qualifications and memberships">
      <ul className="space-y-2 text-sm">
        {(staff.qualifications ?? []).map(q => (
          <li key={q.id} className="flex justify-between gap-2">
            <span><span className="font-medium">{q.title}</span><span className="block text-xs text-muted">{[label(q.kind), q.institution, q.field, q.year].filter(Boolean).join(' · ')}</span></span>
            {staff.can_manage && <Button variant="ghost" onClick={() => remove.mutate(q.id)}>Remove</Button>}
          </li>
        ))}
        {!staff.qualifications?.length && <li className="text-muted">None recorded.</li>}
      </ul>
      {staff.can_manage && (
        <div className="mt-4 space-y-2 border-t border-line pt-3">
          <SelectField label="Kind" value={f.kind} onChange={e => setF({ ...f, kind: e.target.value })}>{['qualification', 'certification', 'membership', 'publication'].map(k => <option key={k} value={k}>{label(k)}</option>)}</SelectField>
          <TextField label="Title" value={f.title} onChange={e => setF({ ...f, title: e.target.value })} />
          <TextField label="Institution or body" value={f.institution} onChange={e => setF({ ...f, institution: e.target.value })} />
          <TextField label="Year" type="number" value={f.year} onChange={e => setF({ ...f, year: e.target.value })} />
          <ErrorNotice error={add.error} />
          <Button variant="secondary" busy={add.isPending} disabled={!f.title.trim()} onClick={() => add.mutate({ ...f, year: f.year ? Number(f.year) : null, institution: f.institution || null, field: f.field || null }, { onSuccess: () => setF({ ...f, title: '', institution: '', year: '' }) })}>Add</Button>
        </div>
      )}
    </Card>
  )
}

/** HR's queue of employment events; approvals link here. */
export function StaffEventsPage() {
  const [params] = useSearchParams()
  const [filters, setFilters] = useState({ status: params.get('id') ? '' : 'in_review', type: '', id: params.get('id') ?? '' })
  const rows = useQuery({ queryKey: ['staff-events', filters], queryFn: () => api<Paginated<StaffEvent>>(`/staff-events${qs(filters)}`) })
  return (
    <>
      <PageHeader title="Employment events" description="Promotions, transfers, leave, discipline and exits recorded by HR. Each takes effect when approved and stays in the staff member's history." actions={<Link className="text-sm font-medium text-brand" to="/approvals">Open approvals</Link>} />
      <Card>
        {filters.id && <p className="mb-3 text-sm">Showing one event. <button className="text-brand" onClick={() => setFilters({ ...filters, id: '' })}>Show all</button></p>}
        <div className="mb-3 grid gap-3 sm:grid-cols-3">
          <SelectField label="Status" value={filters.status} onChange={e => setFilters({ ...filters, status: e.target.value })}>
            <option value="">Any</option>{['in_review', 'returned', 'applied', 'rejected'].map(s => <option key={s} value={s}>{label(s)}</option>)}
          </SelectField>
          <SelectField label="Event" value={filters.type} onChange={e => setFilters({ ...filters, type: e.target.value })}>
            <option value="">Any</option>{EVENT_TYPES.map(t => <option key={t} value={t}>{label(t)}</option>)}
          </SelectField>
        </div>
        <DataTable rows={rows.data?.data} loading={rows.isLoading} rowKey={e => e.id} empty="No events match." columns={[
          { key: 'n', header: 'Staff', render: e => <Link className="text-brand" to={`/staff/${e.staff?.id}`}>{e.staff?.name}<span className="block font-mono text-xs text-muted">{e.staff?.staff_no}</span></Link> },
          { key: 't', header: 'Event', render: e => <>{label(e.type)}<span className="block text-xs text-muted">{eventSummary(e)}</span></> },
          { key: 'd', header: 'Effective', render: e => formatDate(e.effective_on) },
          { key: 'r', header: 'Reason', render: e => e.reason },
          { key: 's', header: 'Status', render: e => <><StatusBadge status={e.status} />{e.workflow?.current_stage && e.status === 'in_review' && <span className="block text-xs text-muted">At: {e.workflow.current_stage}</span>}</> },
          { key: 'w', header: '', render: e => e.workflow && e.status === 'in_review' && <Link className="text-sm text-brand" to={`/approvals/${e.workflow.id}`}>Decide</Link> },
        ]} />
      </Card>
    </>
  )
}
