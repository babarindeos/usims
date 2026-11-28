import { useEffect, useMemo, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, Spinner, StatusBadge, TextAreaField } from '../../design-system'
import { api } from '../../lib/api'
import { useMutate } from '../../lib/useMutate'
import { CATEGORIES, type CatalogueRow, type Check, type MyRegistration, type Registration, type RegistrationForm } from './types'

/** The student's own course registration for a semester (PRD 11.3 to 11.7). */
export function MyCoursesPage() {
  const [params, setParams] = useSearchParams()
  const semester = params.get('semester') ?? ''
  const q = useQuery({ queryKey: ['my-registration', semester], queryFn: () => api<{ data: MyRegistration }>(`/my/registration${semester ? `?semester=${semester}` : ''}`).then(r => r.data) })
  const d = q.data
  if (!d) return q.error ? <ErrorNotice error={q.error} /> : <Spinner />
  const reg = d.registration ?? null

  return (
    <>
      <PageHeader title="My courses" description={`${d.student.matric_no} · ${d.student.programme} · ${d.student.level} level`}
        actions={d.semesters.length > 1 && (
          <SelectField label="Semester" value={String(d.semester?.id ?? '')} onChange={e => setParams({ semester: e.target.value })}>
            {d.semesters.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
          </SelectField>
        )} />
      {!d.semester ? (
        <Card><p className="text-sm text-muted">No academic session is marked as current, so there is no semester to register for yet. The Academic Planning office opens course registration.</p></Card>
      ) : (
        <div className="grid gap-6 lg:grid-cols-3">
          <div className="space-y-6 lg:col-span-2">
            {reg?.status === 'approved'
              ? <ApprovedRegistration data={d} reg={reg} />
              : <Selection key={`${d.semester.id}-${reg?.id ?? 'new'}-${reg?.status ?? ''}`} data={d} reg={reg} />}
            {reg?.history && reg.history.length > 0 && <HistoryCard reg={reg} />}
          </div>
          <div className="space-y-6">
            <Card title={`${d.semester.session}, ${d.semester.name}`}>
              <dl className="space-y-1 text-sm">
                <div className="flex justify-between"><dt className="text-muted">Registration</dt><dd>{period(d.semester.registration_opens_on, d.semester.registration_closes_on)}</dd></div>
                <div className="flex justify-between"><dt className="text-muted">Add and drop</dt><dd>{period(d.semester.add_drop_opens_on, d.semester.add_drop_closes_on)}</dd></div>
                <div className="flex justify-between"><dt className="text-muted">Credit load</dt><dd>{limitText(d.limits)}</dd></div>
              </dl>
              {reg && <p className="mt-3 flex items-center gap-2 text-sm">Your registration: <StatusBadge status={reg.status} /></p>}
              {reg?.workflow && reg.status === 'in_review' && <p className="mt-1 text-xs text-muted">Waiting for: {reg.workflow.current_stage ?? 'approval'}</p>}
              {reg && ['approved', 'in_review'].includes(reg.status) && <Link className="mt-3 inline-block text-sm font-medium text-brand" to={`/registration/form/${reg.id}`}>Registration form</Link>}
            </Card>
            <Card title="Eligibility"><Checklist checks={d.eligibility ?? []} /></Card>
          </div>
        </div>
      )}
    </>
  )
}

const period = (from: string | null, to: string | null) => (from || to ? `${formatDate(from)} to ${formatDate(to)}` : 'Not set')
const limitText = (l?: { min: number | null; max: number | null }) =>
  !l || (l.min === null && l.max === null) ? 'No limit set' : `${l.min ?? 0} to ${l.max ?? 'any'} units`

export function Checklist({ checks }: { checks: Check[] }) {
  return (
    <ul className="space-y-2 text-sm">
      {checks.map(c => (
        <li key={c.check} className="flex gap-2">
          <span aria-hidden className={c.passed ? 'text-ok' : 'text-bad'}>{c.passed ? '✓' : '✗'}</span>
          <span><span className="font-medium">{c.check}</span><span className="sr-only">{c.passed ? ' passed' : ' not met'}</span><span className="block text-xs text-muted">{c.detail}</span></span>
        </li>
      ))}
    </ul>
  )
}

function Selection({ data, reg }: { data: MyRegistration; reg: Registration | null }) {
  const catalogue = useMemo(() => data.catalogue ?? [], [data.catalogue])
  const editable = !reg || ['draft', 'returned'].includes(reg.status)
  const initial = reg ? reg.items.filter(i => i.status !== 'dropped').map(i => i.offering.id) : catalogue.filter(c => c.compulsory && c.available && c.offering).map(c => c.offering!.id)
  const [chosen, setChosen] = useState<string[]>(initial)
  const client = useQueryClient()
  const semesterId = data.semester!.id
  const save = useMutate<{ offerings: string[] }, { data: Registration }>('PUT', `/my/registration/${semesterId}/courses`, [])
  const submit = useMutate<Record<string, never>, { data: Registration }>('POST', `/my/registration/${semesterId}/submit`, [])
  const refresh = () => client.invalidateQueries({ queryKey: ['my-registration'] })
  const units = catalogue.filter(c => c.offering && chosen.includes(c.offering.id)).reduce((t, c) => t + c.units, 0)
  const { min, max } = { min: data.limits?.min ?? null, max: data.limits?.max ?? null }
  const eligible = (data.eligibility ?? []).every(c => c.passed)
  const toggle = (id: string, on: boolean) => setChosen(on ? [...chosen, id] : chosen.filter(x => x !== id))
  const error = save.error ?? submit.error

  return (
    <Card title={editable ? 'Choose your courses' : 'Courses submitted'}>
      {reg?.status === 'returned' && <p className="mb-3 rounded-md border border-warn/30 bg-warn/5 px-3 py-2 text-sm">Your registration was returned for correction. Check the history below, change your courses and submit again.</p>}
      {reg?.status === 'rejected' && <p className="mb-3 text-sm text-bad">Your registration was rejected. Contact your course adviser.</p>}
      <CatalogueTable rows={catalogue} chosen={chosen} onToggle={editable ? toggle : undefined} />
      <p className={`mt-3 flex justify-between border-t border-line pt-2 text-sm font-medium ${(max !== null && units > max) || (min !== null && units < min) ? 'text-bad' : ''}`}>
        <span>Total credit units</span><span>{units}{max !== null && ` of at most ${max}`}{min !== null && `, at least ${min}`}</span>
      </p>
      {reg?.exception_reason && <p className="mt-1 text-xs text-muted">A credit-load exception was granted: {reg.exception_reason}</p>}
      <ErrorNotice error={error} />
      {editable && (
        <div className="mt-3 flex flex-wrap gap-2">
          <Button variant="secondary" busy={save.isPending && !submit.isPending} onClick={async () => { await save.mutateAsync({ offerings: chosen }); refresh() }}>Save selection</Button>
          <Button busy={submit.isPending} disabled={!eligible || chosen.length === 0} onClick={async () => { await save.mutateAsync({ offerings: chosen }); await submit.mutateAsync({}); refresh() }}>Submit for approval</Button>
          {!eligible && <p className="w-full text-xs text-muted">You can save a selection now; submitting needs every eligibility check to pass.</p>}
        </div>
      )}
    </Card>
  )
}

function CatalogueTable({ rows, chosen, onToggle }: { rows: CatalogueRow[]; chosen: string[]; onToggle?: (id: string, on: boolean) => void }) {
  return (
    <DataTable rows={rows} rowKey={r => r.course_id} empty="Your curriculum has no courses offered this semester." columns={[
      { key: 'x', header: '', render: r => r.offering && (onToggle
        ? <input type="checkbox" aria-label={`Register ${r.code}`} disabled={!r.available && !chosen.includes(r.offering.id)} checked={chosen.includes(r.offering.id)} onChange={e => onToggle(r.offering!.id, e.target.checked)} />
        : chosen.includes(r.offering.id) && <span aria-label="selected">✓</span>) },
      { key: 'c', header: 'Course', render: r => <><span className="font-mono text-xs">{r.code}</span> {r.title}{r.corequisites.length > 0 && <span className="block text-xs text-muted">Take with {r.corequisites.map(c => c.code).join(', ')}</span>}</> },
      { key: 'u', header: 'Units', render: r => r.units, className: 'tabular-nums' },
      { key: 'k', header: 'Type', render: r => <>{CATEGORIES[r.category] ?? r.category}{r.elective_group && <span className="block text-xs text-muted">{r.elective_group.name}{r.elective_group.min_units !== null && `, ${r.elective_group.min_units}+ units`}</span>}</> },
      { key: 'o', header: 'Class', render: r => (r.offering ? <>Group {r.offering.group}{r.offering.capacity !== null && <span className="block text-xs text-muted">{r.offering.taken} of {r.offering.capacity} seats</span>}</> : '—') },
      { key: 'r', header: '', render: r => r.reason && <span className="text-xs text-muted">{r.reason}</span> },
    ]} />
  )
}

function ApprovedRegistration({ data, reg }: { data: MyRegistration; reg: Registration }) {
  const live = reg.items.filter(i => i.status !== 'dropped')
  const registeredCourses = new Set(live.map(i => i.code))
  const addable = (data.catalogue ?? []).filter(c => c.available && c.offering && !registeredCourses.has(c.code))
  const [drop, setDrop] = useState<number[]>([])
  const [add, setAdd] = useState<string[]>([])
  const [reason, setReason] = useState('')
  const client = useQueryClient()
  const change = useMutate<{ add: string[]; drop: number[]; reason: string }, { data: Registration }>('POST', `/my/registration/${reg.semester.id}/changes`, [])
  const open = reg.changes?.find(c => c.status === 'in_review')
  const addDropOpen = (data.eligibility ?? []).every(c => c.passed)
  useEffect(() => { if (change.isSuccess) { setDrop([]); setAdd([]); setReason('') } }, [change.isSuccess])
  const units = live.filter(i => !drop.includes(i.id)).reduce((t, i) => t + i.units, 0) + addable.filter(c => add.includes(c.offering!.id)).reduce((t, c) => t + c.units, 0)

  return (
    <>
      <Card title="Registered courses">
        <DataTable rows={reg.items} rowKey={i => i.id} columns={[
          { key: 'd', header: open || !addDropOpen ? '' : 'Drop', render: i => i.status !== 'dropped' && !open && addDropOpen && <input type="checkbox" aria-label={`Drop ${i.code}`} checked={drop.includes(i.id)} onChange={e => setDrop(e.target.checked ? [...drop, i.id] : drop.filter(x => x !== i.id))} /> },
          { key: 'c', header: 'Course', render: i => <span className={i.status === 'dropped' ? 'text-muted line-through' : ''}><span className="font-mono text-xs">{i.code}</span> {i.title}</span> },
          { key: 'u', header: 'Units', render: i => i.units },
          { key: 'k', header: 'Type', render: i => CATEGORIES[i.category] ?? i.category },
          { key: 's', header: 'Status', render: i => <><StatusBadge status={i.status} />{i.via_change && <span className="block text-xs text-muted">added by add/drop</span>}</> },
        ]} />
        <p className="mt-3 flex justify-between border-t border-line pt-2 text-sm font-medium"><span>Total credit units</span><span>{reg.units}</span></p>
      </Card>
      <Card title="Add or drop courses">
        {open ? <p className="text-sm">Your add/drop request ({open.add_count} to add, {open.drop_count} to drop) is waiting for approval.</p>
          : !addDropOpen ? <p className="text-sm text-muted">Add and drop is not open now. See the eligibility checks for the reason.</p>
          : (
            <>
              {addable.length > 0 ? (
                <ul className="mb-3 space-y-1 text-sm">
                  {addable.map(c => (
                    <li key={c.course_id}><label className="flex items-center gap-2">
                      <input type="checkbox" checked={add.includes(c.offering!.id)} onChange={e => setAdd(e.target.checked ? [...add, c.offering!.id] : add.filter(x => x !== c.offering!.id))} />
                      <span className="font-mono text-xs">{c.code}</span> {c.title} ({c.units} units)
                    </label></li>
                  ))}
                </ul>
              ) : <p className="mb-3 text-sm text-muted">No other courses are open to you this semester.</p>}
              <p className="mb-2 text-sm">Load after this change: <span className="font-medium">{units} units</span></p>
              <TextAreaField label="Reason" required value={reason} onChange={e => setReason(e.target.value)} />
              <ErrorNotice error={change.error} />
              <Button className="mt-3" busy={change.isPending} disabled={(!add.length && !drop.length) || !reason.trim()}
                onClick={async () => { await change.mutateAsync({ add, drop, reason }); client.invalidateQueries({ queryKey: ['my-registration'] }) }}>Request change</Button>
            </>
          )}
        {reg.changes && reg.changes.length > 0 && (
          <div className="mt-4"><DataTable rows={reg.changes} rowKey={c => c.id} columns={[
            { key: 'r', header: 'Requested', render: c => formatDate(c.requested_at) },
            { key: 'w', header: 'Change', render: c => <>{c.add_count} add, {c.drop_count} drop<span className="block text-xs text-muted">{c.reason}</span></> },
            { key: 's', header: 'Status', render: c => <StatusBadge status={c.status} /> },
          ]} /></div>
        )}
      </Card>
    </>
  )
}

export function HistoryCard({ reg }: { reg: Registration }) {
  return (
    <Card title="History">
      <ul className="space-y-2 text-sm">
        {reg.history!.map((h, n) => (
          <li key={n}><span className="font-medium">{h.action.replace(/_/g, ' ')}</span> <span className="text-muted">{formatDate(h.at, true)}{h.by && ` by ${h.by}`}</span>
            {h.detail && typeof h.detail.remarks === 'string' && <span className="block text-xs">{h.detail.remarks}</span>}
          </li>
        ))}
      </ul>
    </Card>
  )
}

/** Printable registration form (PRD 11.7). */
export function RegistrationFormPage() {
  const { id } = useParams()
  const q = useQuery({ queryKey: ['registration-form', id], queryFn: () => api<{ data: RegistrationForm }>(`/registrations/${id}/form`).then(r => r.data) })
  const f = q.data
  if (!f) return q.error ? <ErrorNotice error={q.error} /> : <Spinner />
  return (
    <div className="mx-auto max-w-3xl">
      <div className="mb-4 flex justify-end print:hidden"><Button variant="secondary" onClick={() => window.print()}>Print</Button></div>
      <div className="rounded-lg border border-line bg-surface p-8 print:border-0 print:p-0">
        <h1 className="text-center text-lg font-semibold">Course registration form</h1>
        <p className="mb-6 text-center text-sm text-muted">{f.session}, {f.semester}{f.status !== 'approved' && ` · ${f.status.replace('_', ' ')}, not yet approved`}</p>
        <dl className="mb-6 grid grid-cols-2 gap-x-6 gap-y-2 text-sm">
          {([['Name', f.student.name], ['Matric no', f.student.matric_no], ['Programme', f.student.programme], ['Level', f.student.level], ['Department', f.student.department], ['Faculty', f.student.faculty], ['Email', f.student.email], ['Phone', f.student.phone]] as const).map(([k, v]) => (
            <div key={k}><dt className="text-xs uppercase text-muted">{k}</dt><dd>{v ?? '—'}</dd></div>
          ))}
        </dl>
        <table className="w-full text-sm">
          <thead><tr className="border-b border-line text-left"><th className="py-1">Code</th><th>Title</th><th>Type</th><th className="text-right">Units</th></tr></thead>
          <tbody>
            {f.courses.map(c => <tr key={c.code} className="border-b border-line/50"><td className="py-1 font-mono text-xs">{c.code}</td><td>{c.title}</td><td>{CATEGORIES[c.category] ?? c.category}</td><td className="text-right">{c.units}</td></tr>)}
            <tr className="font-medium"><td className="py-1" colSpan={3}>Total</td><td className="text-right">{f.total_units}</td></tr>
          </tbody>
        </table>
        <div className="mt-8 grid gap-4 sm:grid-cols-2">
          {f.approvals.length ? f.approvals.map((a, n) => (
            <div key={n} className="border-t border-line pt-2 text-sm"><p className="font-medium">{a.stage}</p><p>{a.by}</p><p className="text-xs text-muted">Approved {formatDate(a.at, true)}</p></div>
          )) : <p className="text-sm text-muted">No approvals recorded yet.</p>}
        </div>
        <p className="mt-6 text-xs text-muted">Reference {f.id}. Submitted {formatDate(f.submitted_at, true)}{f.approved_at && `, approved ${formatDate(f.approved_at, true)}`}.</p>
      </div>
    </div>
  )
}
