import { useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, Spinner, StatusBadge, TextField } from '../../design-system'
import { api, qs } from '../../lib/api'
import type { Paginated } from '../../lib/types'
import { label, useSessions } from '../academic/shared'
import { SheetView } from './SheetView'
import { SHEET_STATUSES, type Amendment, type ResultSheet, type SheetRow, type TeachingRow } from './types'

/** The lecturer's courses this and earlier semesters, with where each result sheet stands. */
export function TeachingPage() {
  const rows = useQuery({ queryKey: ['my-teaching'], queryFn: () => api<{ data: TeachingRow[] }>('/my/teaching').then(r => r.data) })
  return (
    <>
      <PageHeader title="My teaching" description="Courses you are assigned to teach or examine. Open one to enter scores; submitted sheets go to your head of department, then the college board and senate." />
      <Card>
        {rows.error ? <ErrorNotice error={rows.error} /> : (
          <DataTable rows={rows.data} loading={rows.isLoading} rowKey={r => r.offering_id} empty="You have no active teaching assignments." columns={[
            { key: 'c', header: 'Course', render: r => <Link className="text-brand" to={`/teaching/${r.offering_id}`}>{r.code}<span className="block text-xs text-muted">{r.title}</span></Link> },
            { key: 's', header: 'Semester', render: r => `${r.session}, ${r.semester}` },
            { key: 'g', header: 'Group', render: r => r.group },
            { key: 'r', header: 'Your role', render: r => label(r.role) },
            { key: 'st', header: 'Results', render: r => r.sheet ? <StatusBadge status={r.sheet.status} /> : <span className="text-muted">Not started</span> },
            { key: 'e', header: '', render: r => r.can_enter ? '' : <span className="text-xs text-muted">View only for your role</span> },
          ]} />
        )}
      </Card>
    </>
  )
}

export function ScoreSheetPage() {
  const { offering } = useParams()
  const key = ['offering-results', offering]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: ResultSheet }>(`/offerings/${offering}/results`).then(r => r.data) })
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  return (
    <>
      <PageHeader title={`Results: ${q.data.offering.code}`} description="Scores are saved as you go and graded by the published grading scale." actions={<Link className="text-sm text-brand" to="/teaching">My teaching</Link>} />
      <SheetView key={`${q.data.id}-${q.data.status}`} sheet={q.data} queryKey={key} />
    </>
  )
}

export function ResultSheetDetailPage() {
  const { id } = useParams()
  const key = ['result-sheet', id]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: ResultSheet }>(`/result-sheets/${id}`).then(r => r.data) })
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  return (
    <>
      <PageHeader title={`Result sheet: ${q.data.offering.code}`} actions={<Link className="text-sm text-brand" to="/results">All result sheets</Link>} />
      <SheetView key={`${q.data.id}-${q.data.status}`} sheet={q.data} queryKey={key} />
    </>
  )
}

/** Result sheets in the user's scope; approved sheets can be published together. */
export function ResultSheetsPage() {
  const { can } = useAuth()
  const client = useQueryClient()
  const sessions = useSessions()
  const [filters, setFilters] = useState({ q: '', status: '', semester: '' })
  const [page, setPage] = useState(1)
  const [picked, setPicked] = useState<string[]>([])
  const [state, setState] = useState<{ busy: boolean; error: unknown; note: string }>({ busy: false, error: null, note: '' })
  const rows = useQuery({ queryKey: ['result-sheets', filters, page], queryFn: () => api<Paginated<SheetRow>>(`/result-sheets${qs({ ...filters, page })}`) })
  const set = (k: string, v: string) => { setFilters({ ...filters, [k]: v }); setPage(1); setPicked([]) }
  const toggle = (id: string) => setPicked(p => p.includes(id) ? p.filter(x => x !== id) : [...p, id])
  const publish = async () => {
    setState({ busy: true, error: null, note: '' })
    try {
      const r = await api<{ data: { published: number } }>('/result-sheets/publish', { method: 'POST', body: { sheets: picked } })
      setState({ busy: false, error: null, note: `${r.data.published} sheet(s) published. Students have been notified.` })
      setPicked([])
      await client.invalidateQueries({ queryKey: ['result-sheets'] })
    } catch (error) {
      setState({ busy: false, error, note: '' })
    }
  }
  const canPublish = can('results.publish')

  return (
    <>
      <PageHeader title="Result sheets" description="Every course's results in your scope, from score entry through senate approval to publication." actions={<Link className="text-sm text-brand" to="/results/amendments">Amendments</Link>} />
      <Card actions={canPublish ? <Button disabled={!picked.length} busy={state.busy} onClick={publish}>Publish {picked.length || ''} selected</Button> : undefined}>
        <div className="mb-3 grid gap-3 sm:grid-cols-3">
          <TextField label="Course" placeholder="Code or title" value={filters.q} onChange={e => set('q', e.target.value)} />
          <SelectField label="Status" value={filters.status} onChange={e => set('status', e.target.value)}>
            <option value="">Any</option>{SHEET_STATUSES.map(s => <option key={s} value={s}>{label(s)}</option>)}
          </SelectField>
          <SelectField label="Semester" value={filters.semester} onChange={e => set('semester', e.target.value)}>
            <option value="">Any</option>
            {sessions.data?.flatMap(s => s.semesters.map(m => <option key={m.id} value={m.id}>{s.name}, {m.name}</option>))}
          </SelectField>
        </div>
        {state.note && <p role="status" className="mb-3 rounded-md border border-ok/30 bg-ok/5 px-3 py-2 text-sm">{state.note}</p>}
        {!!state.error && <div className="mb-3"><ErrorNotice error={state.error} /></div>}
        <DataTable rows={rows.data?.data} loading={rows.isLoading} rowKey={r => r.id} empty="No result sheets match." columns={[
          ...(canPublish ? [{ key: 'x', header: '', render: (r: SheetRow) => r.status === 'approved' ? <input type="checkbox" aria-label={`Select ${r.code}`} checked={picked.includes(r.id)} onChange={() => toggle(r.id)} /> : null }] : []),
          { key: 'c', header: 'Course', render: r => <Link className="text-brand" to={`/results/sheets/${r.id}`}>{r.code} ({r.group})<span className="block text-xs text-muted">{r.title}</span></Link> },
          { key: 'd', header: 'Department', render: r => r.department ?? '' },
          { key: 's', header: 'Semester', render: r => `${r.session}, ${r.semester}` },
          { key: 'n', header: 'Students', render: r => r.students, className: 'tabular-nums' },
          { key: 'sb', header: 'Submitted', render: r => formatDate(r.submitted_at) },
          { key: 'st', header: 'Status', render: r => <StatusBadge status={r.status} /> },
        ]} />
        {rows.data?.meta && rows.data.meta.last_page > 1 && (
          <div className="mt-3 flex items-center gap-2 text-sm">
            <Button variant="ghost" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
            <span>Page {page} of {rows.data.meta.last_page}</span>
            <Button variant="ghost" disabled={page >= rows.data.meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
          </div>
        )}
      </Card>
    </>
  )
}

const scoreText = (scores: Record<string, number> | null, remark: string | null) =>
  [scores ? Object.entries(scores).map(([k, v]) => `${k} ${v}`).join(', ') : '', remark ?? ''].filter(Boolean).join('; ') || 'No scores'

/** Requests to change an approved result, each approved through its own chain. */
export function AmendmentsPage() {
  const [params, setParams] = useSearchParams()
  const id = params.get('id') ?? ''
  const [status, setStatus] = useState('')
  const rows = useQuery({ queryKey: ['result-amendments', id, status], queryFn: () => api<Paginated<Amendment>>(`/result-amendments${qs({ id, status })}`) })
  return (
    <>
      <PageHeader title="Result amendments" description="Each amendment adds a new version of the result; the earlier value stays on the record." actions={<Link className="text-sm text-brand" to="/results">Result sheets</Link>} />
      <Card>
        {id && <p className="mb-3 text-sm">Showing one amendment. <button className="text-brand" onClick={() => setParams({})}>Show all</button></p>}
        <div className="mb-3 max-w-xs">
          <SelectField label="Status" value={status} onChange={e => setStatus(e.target.value)}>
            <option value="">Any</option>{['in_review', 'returned', 'applied', 'rejected'].map(s => <option key={s} value={s}>{label(s)}</option>)}
          </SelectField>
        </div>
        <DataTable rows={rows.data?.data} loading={rows.isLoading} rowKey={r => r.id} empty="No amendments match." columns={[
          { key: 's', header: 'Student', render: r => r.student ? <Link className="text-brand" to={`/students/${r.student.id}/academic-record`}>{r.student.name}<span className="block font-mono text-xs text-muted">{r.student.matric_no}</span></Link> : '' },
          { key: 'c', header: 'Course', render: r => r.course },
          { key: 'f', header: 'From', render: r => <span>{r.from.grade ?? '–'} ({r.from.total ?? '–'})<span className="block text-xs text-muted">{scoreText(r.from.scores, r.from.remark)}</span></span> },
          { key: 't', header: 'To', render: r => <span className="text-xs">{scoreText(r.to.scores, r.to.remark)}</span> },
          { key: 'r', header: 'Reason', render: r => <span className="text-xs">{r.reason}<span className="block text-muted">{r.requested_by} · {formatDate(r.requested_at)}</span></span> },
          { key: 'st', header: 'Status', render: r => <span className="space-y-1"><StatusBadge status={r.status} />{r.workflow && <Link className="block text-xs text-brand" to={`/approvals/${r.workflow.id}`}>{r.workflow.reference}</Link>}</span> },
        ]} />
      </Card>
    </>
  )
}
