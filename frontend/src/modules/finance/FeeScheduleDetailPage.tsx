import { useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, StatusBadge, TextAreaField, TextField } from '../../design-system'
import { api, ApiError } from '../../lib/api'
import type { AdmissionConfigRow, OrgUnit, Programme } from '../../lib/types'
import { useMutate } from '../../lib/useMutate'
import { askReason, LEVELS, useConfig } from '../academic/shared'
import { naira, useFeeItems } from './shared'
import { Field } from './ui'
import type { Conditions, FeeSchedule, Installment, ScheduleLine } from './types'

type Preview = { student: { matric_no: string; name: string }; facts: Record<string, unknown>; lines: { id: number; item: string; amount: number; mandatory: boolean }[]; mandatory_total: number }

export function FeeScheduleDetailPage() {
  const { id } = useParams()
  const { can } = useAuth()
  const navigate = useNavigate()
  const key = ['fee-schedule', id!]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: FeeSchedule }>(`/fee-schedules/${id}`).then(r => r.data) })
  const submit = useMutate<{ remarks?: string }>('POST', `/fee-schedules/${id}/submit`, [key, ['fee-schedules']])
  const version = useMutate<void, { data: FeeSchedule }>('POST', `/fee-schedules/${id}/new-version`, [['fee-schedules']])
  const retire = useMutate<{ reason: string }>('POST', `/fee-schedules/${id}/retire`, [key, ['fee-schedules']])
  const s = q.data
  if (!s) return <ErrorNotice error={q.error} />
  const edit = s.editable && can('fees.configure')

  return (
    <>
      <PageHeader title={`${s.name} (v${s.version})`} description={`${s.session?.name ?? ''} · ${s.lines?.length ?? 0} fees`}
        actions={<div className="flex items-center gap-2"><StatusBadge status={s.status} />
          {edit && <Button busy={submit.isPending} onClick={() => submit.mutate({})}>{s.status === 'returned' ? 'Resubmit for approval' : 'Submit for approval'}</Button>}
          {s.status === 'approved' && can('fees.configure') && <Button variant="secondary" busy={version.isPending} onClick={async () => { const r = await version.mutateAsync(); navigate(`/finance/schedules/${r.data.id}`) }}>New version</Button>}
          {s.status === 'approved' && can('fees.approve') && <Button variant="ghost" onClick={() => { const reason = askReason('Why is this schedule being retired? Students already invoiced keep their invoices.'); if (reason) retire.mutate({ reason }) }}>Retire</Button>}
        </div>} />
      <ErrorNotice error={submit.error ?? version.error ?? retire.error} />
      {s.workflow && (
        <p className="mb-4 text-sm text-muted">Approval {s.workflow.reference}: <StatusBadge status={s.workflow.status} /> {s.workflow.current_stage && <>at {s.workflow.current_stage}</>} · <Link className="text-brand" to={`/approvals/${s.workflow.id}`}>Open approval</Link></p>
      )}
      {s.based_on && <p className="mb-4 text-sm text-muted">Copied from <Link className="text-brand" to={`/finance/schedules/${s.based_on.id}`}>version {s.based_on.version}</Link>, which stays in force until this one is approved.</p>}
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <LinesCard s={s} edit={edit} />
          <PreviewCard id={s.id} />
        </div>
        <TermsCard s={s} edit={edit} />
      </div>
    </>
  )
}

function LinesCard({ s, edit }: { s: FeeSchedule; edit: boolean }) {
  const key = ['fee-schedule', s.id]
  const items = useFeeItems()
  const add = useMutate<Record<string, unknown>>('POST', `/fee-schedules/${s.id}/lines`, [key])
  const remove = useMutate<{ line: number }>('DELETE', b => `/fee-schedules/${s.id}/lines/${b.line}`, [key])
  const [form, setForm] = useState({ fee_item: '', amount: '', mandatory: true })
  const [conditions, setConditions] = useState<Conditions>({})
  const err = add.error instanceof ApiError ? add.error : null

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    await add.mutateAsync({ ...form, amount: Number(form.amount), conditions })
    setForm({ fee_item: '', amount: '', mandatory: true })
    setConditions({})
  }

  return (
    <Card title="Fees">
      <DataTable rows={s.lines} rowKey={l => l.id} empty="No fees on this schedule yet." columns={[
        { key: 'i', header: 'Fee', render: l => <>{l.item.name}<span className="block text-xs text-muted">{l.item.category}</span></> },
        { key: 'a', header: 'Amount', render: l => naira(l.amount), className: 'tabular-nums' },
        { key: 'm', header: 'Type', render: l => (l.mandatory ? 'Compulsory' : 'Optional') },
        { key: 'c', header: 'Charged to', render: l => <ConditionSummary c={l.conditions} /> },
        { key: 'x', header: '', render: (l: ScheduleLine) => edit && <Button variant="ghost" onClick={() => remove.mutate({ line: l.id })}>Remove</Button> },
      ]} />
      <p className="mt-2 text-sm text-muted">Compulsory fees charged to everyone: {naira(s.lines?.filter(l => l.mandatory && !Object.keys(l.conditions ?? {}).length).reduce((t, l) => t + l.amount, 0) ?? 0)}</p>
      {edit && (
        <form onSubmit={submit} className="mt-4 space-y-3 border-t border-line pt-4">
          <div className="grid gap-3 sm:grid-cols-4">
            <SelectField label="Fee item" required value={form.fee_item} onChange={e => setForm({ ...form, fee_item: e.target.value })} error={err?.fieldError('fee_item')} className="sm:col-span-2">
              <option value="">Choose…</option>
              {items.data?.map(i => <option key={i.code} value={i.code}>{i.name} ({i.category?.name})</option>)}
            </SelectField>
            <TextField label="Amount (₦)" type="number" min="0.01" step="0.01" required value={form.amount} onChange={e => setForm({ ...form, amount: e.target.value })} error={err?.fieldError('amount')} />
            <SelectField label="Type" value={form.mandatory ? '1' : '0'} onChange={e => setForm({ ...form, mandatory: e.target.value === '1' })}>
              <option value="1">Compulsory</option><option value="0">Optional (student chooses)</option>
            </SelectField>
          </div>
          <ConditionsEditor value={conditions} onChange={setConditions} />
          {err && !err.fieldError('fee_item') && !err.fieldError('amount') && <ErrorNotice error={err} />}
          <Button type="submit" variant="secondary" busy={add.isPending}>Add fee</Button>
        </form>
      )}
    </Card>
  )
}

export function ConditionSummary({ c }: { c: Conditions }) {
  const parts = [
    c.programmes?.length && `Programmes ${c.programmes.join(', ')}`,
    c.org_units?.length && `${c.org_units.length} unit(s)`,
    c.levels?.length && `Levels ${c.levels.join(', ')}`,
    c.admission_categories?.length && `Entry ${c.admission_categories.join(', ')}`,
    c.study_modes?.length && `Mode ${c.study_modes.join(', ')}`,
    c.residency && (c.residency === 'domestic' ? 'Home students' : 'International students'),
    c.entry && (c.entry === 'new' ? 'New students' : 'Returning students'),
  ].filter(Boolean)
  return <span className="text-xs">{parts.length ? parts.join(' · ') : 'Everyone'}</span>
}

/** Who a fee applies to. Leave a list empty to mean everyone. */
function ConditionsEditor({ value, onChange }: { value: Conditions; onChange: (c: Conditions) => void }) {
  const programmes = useQuery({ queryKey: ['programmes', 'all'], queryFn: () => api<{ data: Programme[] }>('/programmes').then(r => r.data), staleTime: 60_000 })
  const units = useQuery({ queryKey: ['org-units', 'academic'], queryFn: () => api<{ data: OrgUnit[] }>('/org-units').then(r => r.data.filter(u => u.type?.is_academic)), staleTime: 60_000 })
  const categories = useQuery({ queryKey: ['admission-config', 'categories', false], queryFn: () => api<{ data: AdmissionConfigRow[] }>('/admission-config/categories').then(r => r.data), staleTime: 60_000 })
  const modes = useConfig('study-modes')
  const multi = (key: keyof Conditions, options: { value: string; label: string }[], label: string, numeric = false) => (
    <label className="block text-sm">
      <span className="mb-1 block font-medium">{label}</span>
      <select multiple className="h-24 w-full rounded-md border border-line bg-surface px-2 py-1 text-sm" aria-label={label}
        value={((value[key] as (string | number)[] | undefined) ?? []).map(String)}
        onChange={e => onChange({ ...value, [key]: Array.from(e.target.selectedOptions).map(o => (numeric ? Number(o.value) : o.value)) })}>
        {options.map(o => <option key={o.value} value={o.value}>{o.label}</option>)}
      </select>
    </label>
  )
  return (
    <details className="rounded-md border border-line p-3">
      <summary className="cursor-pointer text-sm font-medium">Charge only to… <span className="font-normal text-muted">(optional; nothing selected means everyone)</span></summary>
      <div className="mt-3 grid gap-3 sm:grid-cols-3">
        {multi('programmes', (programmes.data ?? []).map(p => ({ value: p.code, label: `${p.code} ${p.name}` })), 'Programmes')}
        {multi('org_units', (units.data ?? []).map(u => ({ value: u.id, label: u.name })), 'Faculties or departments')}
        {multi('levels', LEVELS.map(l => ({ value: String(l), label: `${l} level` })), 'Levels', true)}
        {multi('admission_categories', (categories.data ?? []).map(c => ({ value: c.code ?? '', label: c.name })), 'Admission categories')}
        {multi('study_modes', (modes.data ?? []).map(m => ({ value: m.code, label: m.name })), 'Study modes')}
        <div className="space-y-3">
          <SelectField label="Residency" value={value.residency ?? ''} onChange={e => onChange({ ...value, residency: (e.target.value || undefined) as Conditions['residency'] })}>
            <option value="">Everyone</option><option value="domestic">Home students</option><option value="international">International students</option>
          </SelectField>
          <SelectField label="New or returning" value={value.entry ?? ''} onChange={e => onChange({ ...value, entry: (e.target.value || undefined) as Conditions['entry'] })}>
            <option value="">Everyone</option><option value="new">New students (admitted this session)</option><option value="returning">Returning students</option>
          </SelectField>
        </div>
      </div>
    </details>
  )
}

function TermsCard({ s, edit }: { s: FeeSchedule; edit: boolean }) {
  const save = useMutate<Record<string, unknown>>('PATCH', `/fee-schedules/${s.id}`, [['fee-schedule', s.id]])
  const [form, setForm] = useState({ due_on: s.due_on ?? '', late_fee_amount: String(s.late_fee_amount || ''), late_fee_after: s.late_fee_after ?? '', notes: s.notes ?? '' })
  const [plan, setPlan] = useState<Installment[]>(s.installments)
  const err = save.error instanceof ApiError ? save.error : null
  const total = plan.reduce((t, p) => t + Number(p.percent || 0), 0)

  if (!edit) {
    return (
      <Card title="Terms">
        <dl className="space-y-3">
          <Field label="Due">{formatDate(s.due_on)}</Field>
          <Field label="Late charge">{s.late_fee_amount ? `${naira(s.late_fee_amount)} after ${formatDate(s.late_fee_after)}` : 'None'}</Field>
          <Field label="Instalments">{s.installments.length ? s.installments.map(p => `${p.label} ${p.percent}%`).join(', ') : 'Full payment'}</Field>
          {s.approved_at && <Field label="Approved">{formatDate(s.approved_at, true)}</Field>}
          {s.retired_at && <Field label="Retired">{formatDate(s.retired_at)}: {s.retire_reason}</Field>}
          {s.notes && <Field label="Notes">{s.notes}</Field>}
        </dl>
      </Card>
    )
  }
  return (
    <Card title="Terms">
      <form className="space-y-3" onSubmit={e => { e.preventDefault(); save.mutate({ ...form, due_on: form.due_on || null, late_fee_after: form.late_fee_after || null, late_fee_amount: Number(form.late_fee_amount || 0), installments: plan.length ? plan : null }) }}>
        <TextField label="Due date" type="date" value={form.due_on} onChange={e => setForm({ ...form, due_on: e.target.value })} />
        <TextField label="Late charge (₦)" type="number" min="0" value={form.late_fee_amount} onChange={e => setForm({ ...form, late_fee_amount: e.target.value })} />
        <TextField label="Charged on open invoices after" type="date" value={form.late_fee_after} onChange={e => setForm({ ...form, late_fee_after: e.target.value })} />
        <div>
          <p className="mb-1 text-sm font-medium">Instalments</p>
          <p className="mb-2 text-xs text-muted">Leave empty for full payment. Percentages must add up to 100.</p>
          {plan.map((p, i) => (
            <div key={i} className="mb-2 flex gap-2">
              <TextField label={`Instalment ${i + 1}`} value={p.label} onChange={e => setPlan(plan.map((x, j) => (j === i ? { ...x, label: e.target.value } : x)))} />
              <TextField label="%" type="number" min="1" max="100" value={String(p.percent)} onChange={e => setPlan(plan.map((x, j) => (j === i ? { ...x, percent: Number(e.target.value) } : x)))} className="w-20" />
              <Button type="button" variant="ghost" className="self-end" onClick={() => setPlan(plan.filter((_, j) => j !== i))}>×</Button>
            </div>
          ))}
          <Button type="button" variant="ghost" onClick={() => setPlan([...plan, { label: plan.length ? 'Balance' : 'First instalment', percent: Math.max(100 - total, 1) }])}>Add instalment</Button>
          {plan.length > 0 && <p className={`text-xs ${total === 100 ? 'text-muted' : 'text-bad'}`}>Total {total}%</p>}
        </div>
        <TextAreaField label="Notes" value={form.notes} onChange={e => setForm({ ...form, notes: e.target.value })} />
        <ErrorNotice error={err} />
        <Button type="submit" variant="secondary" busy={save.isPending}>Save terms</Button>
      </form>
    </Card>
  )
}

function PreviewCard({ id }: { id: string }) {
  const [term, setTerm] = useState('')
  const [query, setQuery] = useState('')
  const preview = useQuery({ queryKey: ['fee-preview', id, query], enabled: !!query, retry: false, queryFn: () => api<{ data: Preview }>(`/fee-schedules/${id}/preview?student=${encodeURIComponent(query)}`).then(r => r.data) })
  return (
    <Card title="Check a student">
      <form className="flex gap-2" onSubmit={e => { e.preventDefault(); setQuery(term.trim()) }}>
        <TextField label="Matric or student number" value={term} onChange={e => setTerm(e.target.value)} />
        <Button type="submit" variant="secondary" className="self-end">Show charges</Button>
      </form>
      <ErrorNotice error={preview.error} />
      {preview.data && (
        <div className="mt-3 text-sm">
          <p className="font-medium">{preview.data.student.name} ({preview.data.student.matric_no})</p>
          <p className="mb-2 text-xs text-muted">{['programme', 'level', 'admission_category', 'study_mode', 'residency', 'entry'].map(k => `${k.replace('_', ' ')}: ${String(preview.data!.facts[k] ?? '—')}`).join(' · ')}</p>
          <ul className="space-y-1">{preview.data.lines.map(l => <li key={l.id} className="flex justify-between"><span>{l.item}{!l.mandatory && ' (optional)'}</span><span className="tabular-nums">{naira(l.amount)}</span></li>)}</ul>
          <p className="mt-2 flex justify-between border-t border-line pt-2 font-medium"><span>Compulsory total</span><span>{naira(preview.data.mandatory_total)}</span></p>
        </div>
      )}
    </Card>
  )
}
