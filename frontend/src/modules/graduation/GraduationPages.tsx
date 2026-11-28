import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, Spinner, StatusBadge, TextAreaField, TextField } from '../../design-system'
import { api, qs } from '../../lib/api'
import type { OrgUnit, Paginated, Programme } from '../../lib/types'
import { useMutate } from '../../lib/useMutate'
import { label, useSessions } from '../academic/shared'
import { Field } from '../finance/ui'
import { CANDIDATE_STATUSES, type Award, type Candidate, type Check, type ClearanceRow, type GraduationList, type GraduationListDetail } from './types'

/** Requirement checks with a tick or cross, shared by staff and student views. */
export function Checks({ checks }: { checks: Check[] }) {
  return (
    <ul className="space-y-2 text-sm">
      {checks.map(c => (
        <li key={c.check} className="flex gap-2">
          <span aria-hidden className={c.passed ? 'text-ok' : 'text-bad'}>{c.passed ? '✓' : '✗'}</span>
          <span><b>{c.check}</b><span className="sr-only">{c.passed ? ' (met)' : ' (not met)'}</span><span className="block text-muted">{c.detail}</span></span>
        </li>
      ))}
    </ul>
  )
}

function useCurrentSession() {
  const sessions = useSessions()
  return { sessions, current: sessions.data?.find(s => s.is_current) ?? sessions.data?.[0] }
}

function Pager({ meta, page, setPage }: { meta?: { last_page: number; total: number }; page: number; setPage: (n: number) => void }) {
  if (!meta || meta.last_page <= 1) return null
  return (
    <div className="mt-3 flex items-center gap-2 text-sm">
      <Button variant="ghost" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
      <span>Page {page} of {meta.last_page} ({meta.total})</span>
      <Button variant="ghost" disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
    </div>
  )
}

function Nominate({ sessionId }: { sessionId: number }) {
  const programmes = useQuery({ queryKey: ['programmes', ''], queryFn: () => api<{ data: Programme[] }>('/programmes').then(r => r.data) })
  const [form, setForm] = useState({ programme_id: '', min_level: '' })
  const [matric, setMatric] = useState('')
  const bulk = useMutate<object, { data: { nominated: number; not_eligible: { matric_no: string; reasons: string[] }[] } }>('POST', '/graduation-candidates/bulk', [['graduation-candidates']])
  const one = useMutate<{ student_id: string; session_id: number }>('POST', '/graduation-candidates', [['graduation-candidates']])
  const [lookup, setLookup] = useState<unknown>(null)
  const nominateOne = async () => {
    setLookup(null)
    try {
      const found = await api<Paginated<{ id: string; matric_no: string }>>(`/students${qs({ q: matric.trim() })}`)
      const s = found.data.find(x => x.matric_no.toLowerCase() === matric.trim().toLowerCase())
      if (!s) { setLookup(new Error(`No student with matric number ${matric}.`)); return }
      one.mutate({ student_id: s.id, session_id: sessionId }, { onSuccess: () => setMatric('') })
    } catch (e) { setLookup(e) }
  }
  return (
    <Card title="Nominate graduands">
      <p className="mb-3 text-sm text-muted">Only students who meet every requirement of their programme's graduation policy are nominated. Nominating starts clearance with every configured office.</p>
      <div className="grid gap-3 sm:grid-cols-[1fr_8rem_auto] sm:items-end">
        <SelectField label="Programme" value={form.programme_id} onChange={e => setForm({ ...form, programme_id: e.target.value })}>
          <option value="">Every programme in your scope</option>{programmes.data?.map(p => <option key={p.id} value={p.id}>{p.code}: {p.name}</option>)}
        </SelectField>
        <TextField label="From level" type="number" value={form.min_level} onChange={e => setForm({ ...form, min_level: e.target.value })} />
        <Button busy={bulk.isPending} onClick={() => bulk.mutate({ session_id: sessionId, programme_id: form.programme_id || null, min_level: form.min_level ? Number(form.min_level) : null })}>Check and nominate</Button>
      </div>
      {bulk.data && (
        <div className="mt-3 text-sm" role="status">
          <p className="text-ok">{bulk.data.data.nominated} student(s) nominated.</p>
          {bulk.data.data.not_eligible.length > 0 && <details className="mt-1"><summary>{bulk.data.data.not_eligible.length} not yet eligible</summary>
            <ul className="mt-1 text-xs">{bulk.data.data.not_eligible.map(n => <li key={n.matric_no}><span className="font-mono">{n.matric_no}</span>: {n.reasons.join(', ')}</li>)}</ul></details>}
        </div>
      )}
      <div className="mt-4 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
        <TextField label="Or one student by matric number" value={matric} onChange={e => setMatric(e.target.value)} />
        <Button variant="secondary" busy={one.isPending} disabled={!matric.trim()} onClick={nominateOne}>Nominate</Button>
      </div>
      {(bulk.error || one.error || !!lookup) && <div className="mt-3"><ErrorNotice error={bulk.error ?? one.error ?? lookup} /></div>}
    </Card>
  )
}

export function CandidatesPage() {
  const { can } = useAuth()
  const { sessions, current } = useCurrentSession()
  const [filters, setFilters] = useState({ q: '', status: '', session: '' })
  const [page, setPage] = useState(1)
  const session = filters.session || String(current?.id ?? '')
  const rows = useQuery({ queryKey: ['graduation-candidates', filters, session, page], queryFn: () => api<Paginated<Candidate>>(`/graduation-candidates${qs({ ...filters, session, page })}`), enabled: !!session })
  const set = (k: string, v: string) => { setFilters({ ...filters, [k]: v }); setPage(1) }
  return (
    <>
      <PageHeader title="Graduation" description="Candidates move from clearance to a graduating list, senate approval and the award." actions={<><Link className="text-sm text-brand" to="/graduation/lists">Graduating lists</Link><Link className="text-sm text-brand" to="/graduation/awards">Awards</Link></>} />
      <div className="space-y-6">
        {can('graduation.manage') && current && <Nominate sessionId={Number(session)} />}
        <Card title="Candidates">
          <div className="mb-3 grid gap-3 sm:grid-cols-3">
            <TextField label="Search" placeholder="Matric no or name" value={filters.q} onChange={e => set('q', e.target.value)} />
            <SelectField label="Status" value={filters.status} onChange={e => set('status', e.target.value)}><option value="">Any</option>{CANDIDATE_STATUSES.map(s => <option key={s} value={s}>{label(s)}</option>)}</SelectField>
            <SelectField label="Graduating session" value={session} onChange={e => set('session', e.target.value)}>{sessions.data?.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</SelectField>
          </div>
          <DataTable rows={rows.data?.data} loading={rows.isLoading} rowKey={r => r.id} empty="No candidates yet." columns={[
            { key: 's', header: 'Student', render: r => <Link className="text-brand" to={`/graduation/candidates/${r.id}`}>{r.student.name}<span className="block font-mono text-xs text-muted">{r.student.matric_no}</span></Link> },
            { key: 'p', header: 'Programme', render: r => r.student.programme },
            { key: 'g', header: 'CGPA and class', render: r => <>{r.cgpa?.toFixed(2) ?? '–'}<span className="block text-xs text-muted">{r.degree_class ?? 'Unclassified'}</span></> },
            { key: 'c', header: 'Clearance', render: r => <span className="tabular-nums">{r.clearance.cleared} of {r.clearance.total}{r.clearance.refused > 0 && <span className="block text-xs text-bad">{r.clearance.refused} refused</span>}</span> },
            { key: 'l', header: 'List', render: r => r.list ? <Link className="text-xs text-brand" to={`/graduation/lists/${r.list.id}`}>{r.list.title}</Link> : '' },
            { key: 'st', header: 'Status', render: r => <StatusBadge status={r.status} /> },
          ]} />
          <Pager meta={rows.data?.meta} page={page} setPage={setPage} />
        </Card>
      </div>
    </>
  )
}

export function CandidateDetailPage() {
  const { id } = useParams()
  const { can } = useAuth()
  const key = ['graduation-candidate', id!]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: Candidate }>(`/graduation-candidates/${id}`).then(r => r.data) })
  const [reason, setReason] = useState('')
  const withdraw = useMutate<{ reason: string }>('POST', `/graduation-candidates/${id}/withdraw`, [key])
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  const c = q.data
  return (
    <>
      <PageHeader title={`${c.student.name}: graduation`} description={`${c.student.matric_no} · ${c.student.programme} · ${c.session}`} actions={<><StatusBadge status={c.status} /><Link className="text-sm text-brand" to={`/students/${c.student.id}/academic-record`}>Academic record</Link></>} />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Card title="Clearance">
            <ul className="divide-y divide-line">
              {c.clearances?.map(x => (
                <li key={x.id} className="py-3 text-sm">
                  <div className="flex justify-between"><span><b>{x.unit}</b> <span className="text-muted">{x.office}</span></span><StatusBadge status={x.status} /></div>
                  {x.remarks && <p className="text-muted">{x.remarks}</p>}
                  {x.history && x.history.length > 1 && <ul className="mt-1 text-xs text-muted">{x.history.map((h, i) => <li key={i}>{label(h.to)} by {h.by ?? 'system'}, {formatDate(h.at, true)}{h.remarks && `: ${h.remarks}`}</li>)}</ul>}
                </li>
              ))}
              {!c.clearances?.length && <li className="py-2 text-sm text-muted">No clearance offices are configured.</li>}
            </ul>
          </Card>
          <Card title="Requirements when nominated"><Checks checks={c.eligibility ?? []} /></Card>
        </div>
        <div className="space-y-6">
          <Card title="Outcome">
            <dl className="grid gap-3">
              <Field label="CGPA">{c.cgpa?.toFixed(2) ?? '–'}</Field>
              <Field label="Class of degree">{c.degree_class ?? 'Unclassified'}</Field>
              <Field label="Units earned">{c.units_earned}</Field>
              <Field label="Graduating list">{c.list ? <Link className="text-brand" to={`/graduation/lists/${c.list.id}`}>{c.list.title}</Link> : 'Not listed yet'}</Field>
              {c.award && <Field label="Award">{c.award.award_no}{c.award.certificate_no && ` · certificate ${c.award.certificate_no}`}</Field>}
              {c.withdrawn_reason && <Field label="Withdrawn">{c.withdrawn_reason}</Field>}
            </dl>
          </Card>
          {can('graduation.manage') && !['awarded', 'withdrawn'].includes(c.status) && (
            <Card title="Withdraw candidate">
              <TextAreaField label="Reason" value={reason} onChange={e => setReason(e.target.value)} />
              {withdraw.error && <ErrorNotice error={withdraw.error} />}
              <Button variant="danger" className="mt-2" disabled={reason.trim().length < 5} busy={withdraw.isPending} onClick={() => withdraw.mutate({ reason })}>Withdraw</Button>
            </Card>
          )}
        </div>
      </div>
    </>
  )
}

/** Each office's queue of graduands waiting for clearance. */
export function ClearanceQueuePage() {
  const [status, setStatus] = useState('pending')
  const rows = useQuery({ queryKey: ['graduation-clearances', status], queryFn: () => api<Paginated<ClearanceRow>>(`/graduation-clearances${qs({ status })}`) })
  const [remarks, setRemarks] = useState<Record<number, string>>({})
  const decide = useMutate<{ id: number; status: string; remarks: string | null }>('POST', b => `/graduation-clearances/${b.id}`, [['graduation-clearances']])
  return (
    <>
      <PageHeader title="Graduation clearance" description="Graduands waiting on your office. Refusing needs a note saying what the student must resolve; you can clear them later." />
      <Card>
        <div className="mb-3 max-w-xs"><SelectField label="Show" value={status} onChange={e => setStatus(e.target.value)}><option value="pending">Waiting</option><option value="refused">Refused</option><option value="cleared">Cleared</option><option value="all">All</option></SelectField></div>
        {decide.error && <div className="mb-3"><ErrorNotice error={decide.error} /></div>}
        <DataTable rows={rows.data?.data} loading={rows.isLoading} rowKey={r => r.id} empty="Nothing is waiting for your office." columns={[
          { key: 's', header: 'Graduand', render: r => <Link className="text-brand" to={`/graduation/candidates/${r.candidate.id}`}>{r.candidate.name}<span className="block font-mono text-xs text-muted">{r.candidate.matric_no}</span></Link> },
          { key: 'u', header: 'Clearing for', render: r => <>{r.unit}<span className="block text-xs text-muted">{r.office}</span></> },
          { key: 'p', header: 'Programme', render: r => r.candidate.programme },
          { key: 'st', header: 'Status', render: r => <><StatusBadge status={r.status} />{r.remarks && <span className="block text-xs text-muted">{r.remarks}</span>}</> },
          { key: 'a', header: 'Decision', render: r => (
            <div className="flex min-w-56 flex-col gap-1">
              <input aria-label={`Note for ${r.candidate.matric_no}`} className="rounded border border-line px-2 py-1 text-xs" placeholder="Note (required to refuse)" value={remarks[r.id] ?? ''} onChange={e => setRemarks({ ...remarks, [r.id]: e.target.value })} />
              <div className="flex gap-2">
                {r.status !== 'cleared' && <Button variant="secondary" onClick={() => decide.mutate({ id: r.id, status: 'cleared', remarks: remarks[r.id] || null })}>Clear</Button>}
                {r.status !== 'refused' && <Button variant="ghost" onClick={() => decide.mutate({ id: r.id, status: 'refused', remarks: remarks[r.id] || null })}>Refuse</Button>}
              </div>
            </div>
          ) },
        ]} />
      </Card>
    </>
  )
}

export function GraduationListsPage() {
  const { can } = useAuth()
  const { sessions, current } = useCurrentSession()
  const lists = useQuery({ queryKey: ['graduation-lists'], queryFn: () => api<{ data: GraduationList[] }>('/graduation-lists').then(r => r.data) })
  const faculties = useQuery({ queryKey: ['org-units'], queryFn: () => api<{ data: OrgUnit[] }>('/org-units').then(r => r.data) })
  const [form, setForm] = useState({ title: '', faculty_id: '', session_id: '', award_date: '' })
  const create = useMutate<object>('POST', '/graduation-lists', [['graduation-lists']])
  const sessionId = form.session_id || String(current?.id ?? '')
  return (
    <>
      <PageHeader title="Graduating lists" description="Lists of cleared graduands, endorsed by the faculty board and approved by senate. Approval awards the degrees." />
      <div className="space-y-6">
        {can('graduation.manage') && (
          <Card title="New list">
            <form className="grid gap-3 sm:grid-cols-4 sm:items-end" onSubmit={e => { e.preventDefault(); create.mutate({ ...form, session_id: Number(sessionId), faculty_id: form.faculty_id || null, award_date: form.award_date || null }, { onSuccess: () => setForm({ ...form, title: '' }) }) }}>
              <TextField label="Title" value={form.title} onChange={e => setForm({ ...form, title: e.target.value })} required />
              <SelectField label="Faculty or college" value={form.faculty_id} onChange={e => setForm({ ...form, faculty_id: e.target.value })}>
                <option value="">Whole university</option>{faculties.data?.filter(u => ['faculty', 'college'].includes(u.type?.code ?? '')).map(u => <option key={u.id} value={u.id}>{u.name}</option>)}
              </SelectField>
              <SelectField label="Session" value={sessionId} onChange={e => setForm({ ...form, session_id: e.target.value })}>{sessions.data?.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</SelectField>
              <TextField label="Award date" type="date" value={form.award_date} onChange={e => setForm({ ...form, award_date: e.target.value })} />
              {create.error && <div className="sm:col-span-4"><ErrorNotice error={create.error} /></div>}
              <div><Button type="submit" busy={create.isPending}>Create list</Button></div>
            </form>
          </Card>
        )}
        <Card>
          <DataTable rows={lists.data} loading={lists.isLoading} rowKey={r => r.id} empty="No graduating lists yet." columns={[
            { key: 't', header: 'List', render: r => <Link className="text-brand" to={`/graduation/lists/${r.id}`}>{r.title}</Link> },
            { key: 'f', header: 'Faculty', render: r => r.faculty?.name ?? 'Whole university' },
            { key: 's', header: 'Session', render: r => r.session.name },
            { key: 'n', header: 'Graduands', render: r => String(r.candidates ?? 0), className: 'tabular-nums' },
            { key: 'st', header: 'Status', render: r => <StatusBadge status={r.status} /> },
          ]} />
        </Card>
      </div>
    </>
  )
}

export function GraduationListDetailPage() {
  const { id } = useParams()
  const key = ['graduation-list', id!]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: GraduationListDetail }>(`/graduation-lists/${id}`).then(r => r.data) })
  const cleared = useQuery({ queryKey: ['graduation-candidates', 'cleared', q.data?.session.id], queryFn: () => api<Paginated<Candidate>>(`/graduation-candidates${qs({ status: 'cleared', session: q.data!.session.id, per_page: 200 })}`).then(r => r.data), enabled: !!q.data?.can.edit })
  const [picked, setPicked] = useState<string[]>([])
  const add = useMutate<{ candidates: string[] }>('POST', `/graduation-lists/${id}/candidates`, [key, ['graduation-candidates']])
  const remove = useMutate<{ id: string }>('DELETE', b => `/graduation-lists/${id}/candidates/${b.id}`, [key, ['graduation-candidates']])
  const submit = useMutate<object>('POST', `/graduation-lists/${id}/submit`, [key])
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  const l = q.data
  return (
    <>
      <PageHeader title={l.title} description={`${l.faculty?.name ?? 'Whole university'} · ${l.session.name}${l.award_date ? ` · award date ${formatDate(l.award_date)}` : ''}`}
        actions={<><StatusBadge status={l.status} /><button className="text-sm text-brand" onClick={() => window.print()}>Print convocation list</button></>} />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Card title={`Graduands (${l.candidates.length})`} actions={l.can.edit && l.candidates.length > 0 ? <Button busy={submit.isPending} onClick={() => submit.mutate({})}>Submit for approval</Button> : undefined}>
            {submit.error && <div className="mb-3"><ErrorNotice error={submit.error} /></div>}
            <DataTable rows={l.candidates} rowKey={r => r.id} empty="No graduands on this list yet." columns={[
              { key: 'm', header: 'Matric no', render: r => <span className="font-mono text-xs">{r.student.matric_no}</span> },
              { key: 'n', header: 'Name', render: r => <Link className="text-brand" to={`/graduation/candidates/${r.id}`}>{r.student.name}</Link> },
              { key: 'p', header: 'Programme', render: r => r.student.programme },
              { key: 'c', header: 'Class', render: r => <>{r.degree_class ?? 'Unclassified'}<span className="block text-xs text-muted">CGPA {r.cgpa?.toFixed(2)}</span></> },
              { key: 'a', header: '', render: r => r.award ? <span className="text-xs">{r.award.award_no}</span> : l.can.edit ? <button className="text-xs text-bad" onClick={() => remove.mutate({ id: r.id })}>Remove</button> : null },
            ]} />
          </Card>
          {l.can.edit && (
            <Card title="Add cleared candidates" actions={<Button variant="secondary" disabled={!picked.length} busy={add.isPending} onClick={() => add.mutate({ candidates: picked }, { onSuccess: () => setPicked([]) })}>Add {picked.length || ''}</Button>}>
              {add.error && <div className="mb-3"><ErrorNotice error={add.error} /></div>}
              {cleared.data?.length === 0 && <p className="text-sm text-muted">No fully cleared candidates are waiting for a list.</p>}
              <ul className="space-y-1 text-sm">
                {cleared.data?.map(c => (
                  <li key={c.id}><label className="flex items-center gap-2"><input type="checkbox" checked={picked.includes(c.id)} onChange={() => setPicked(p => p.includes(c.id) ? p.filter(x => x !== c.id) : [...p, c.id])} />
                    <span className="font-mono text-xs">{c.student.matric_no}</span> {c.student.name} <span className="text-muted">· {c.student.programme} · {c.degree_class ?? 'Unclassified'}</span></label></li>
                ))}
              </ul>
            </Card>
          )}
        </div>
        <div className="space-y-6">
          <Card title="Classes of degree">
            <ul className="text-sm">{Object.entries(l.classes).map(([k, v]) => <li key={k} className="flex justify-between"><span>{k}</span><span className="tabular-nums">{v}</span></li>)}</ul>
            {Object.keys(l.classes).length === 0 && <p className="text-sm text-muted">None yet.</p>}
          </Card>
          <Card title="Approval" actions={l.workflow ? <Link className="text-sm text-brand" to={`/approvals/${l.workflow.id}`}>{l.workflow.reference}</Link> : undefined}>
            {!l.workflow ? <p className="text-sm text-muted">Not submitted yet.</p> : (
              <ul className="space-y-2 text-sm">
                {l.workflow.status === 'in_progress' && <li>With {l.workflow.current_stage}.</li>}
                {l.workflow.actions.map((a, i) => <li key={i}><b>{a.action}</b> {a.stage && `at ${a.stage}`} by {a.by} <span className="text-muted">{formatDate(a.at, true)}</span>{a.remarks && <span className="block text-muted">“{a.remarks}”</span>}</li>)}
              </ul>
            )}
          </Card>
        </div>
      </div>
    </>
  )
}

export function AwardsPage() {
  const { can } = useAuth()
  const { sessions } = useCurrentSession()
  const [filters, setFilters] = useState({ q: '', session: '' })
  const [page, setPage] = useState(1)
  const rows = useQuery({ queryKey: ['degree-awards', filters, page], queryFn: () => api<Paginated<Award>>(`/degree-awards${qs({ ...filters, page })}`) })
  const certify = useMutate<{ id: string }>('POST', b => `/degree-awards/${b.id}/certificate`, [['degree-awards']])
  return (
    <>
      <PageHeader title="Degree awards" description="Awards approved by senate. Records are permanent; the certificate number is recorded once when the certificate is produced." />
      <Card>
        <div className="mb-3 grid gap-3 sm:grid-cols-2">
          <TextField label="Search" placeholder="Award no or matric no" value={filters.q} onChange={e => { setFilters({ ...filters, q: e.target.value }); setPage(1) }} />
          <SelectField label="Session" value={filters.session} onChange={e => { setFilters({ ...filters, session: e.target.value }); setPage(1) }}><option value="">Any</option>{sessions.data?.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</SelectField>
        </div>
        {certify.error && <div className="mb-3"><ErrorNotice error={certify.error} /></div>}
        <DataTable rows={rows.data?.data} loading={rows.isLoading} rowKey={r => r.id} empty="No degrees awarded yet." columns={[
          { key: 'n', header: 'Award no', render: r => <span className="font-mono text-xs">{r.award_no}</span> },
          { key: 's', header: 'Graduate', render: r => <Link className="text-brand" to={`/students/${r.student.id}/academic-record`}>{r.student.name}<span className="block font-mono text-xs text-muted">{r.student.matric_no}</span></Link> },
          { key: 'a', header: 'Award', render: r => <>{r.award}<span className="block text-xs text-muted">{r.programme}</span></> },
          { key: 'c', header: 'Class', render: r => <>{r.degree_class ?? 'Unclassified'}<span className="block text-xs text-muted">CGPA {r.cgpa?.toFixed(2)}</span></> },
          { key: 'd', header: 'Awarded', render: r => formatDate(r.awarded_on) },
          { key: 'cert', header: 'Certificate', render: r => r.certificate_no ?? (can('graduation.certify') ? <Button variant="secondary" onClick={() => certify.mutate({ id: r.id })}>Record certificate</Button> : <span className="text-muted">Not issued</span>) },
        ]} />
        <Pager meta={rows.data?.meta} page={page} setPage={setPage} />
      </Card>
    </>
  )
}
