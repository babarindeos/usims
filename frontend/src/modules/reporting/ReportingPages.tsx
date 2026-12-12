import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Button, Card, ErrorNotice, PageHeader, SelectField, Spinner, Stat, StatusBadge, TextField, formatDate } from '../../design-system'
import { api, download, qs } from '../../lib/api'
import type { Programme } from '../../lib/types'
import { LEVELS, label, useAcademicUnits, useSessions } from '../academic/shared'
import { useOverview } from './useOverview'

export type Count = { label: string; count: number }
type ReportDef = { key: string; title: string; description: string; filters: string[]; columns: Record<string, string>; can_export: boolean }
type ReportPage = { data: Record<string, unknown>[]; columns: Record<string, string>; meta: { current_page: number; last_page: number; total: number } }
export type Overview = {
  scope: string; session: { id: number; name: string } | null
  students?: { total: number; active: number; new: number | null; graduated: number; by_status: Count[]; by_level: Count[]; by_programme: Count[]; by_department: Count[]; by_faculty: Count[]; by_category: Count[] }
  admissions?: { applications: number; offers: number; accepted: number; matriculated: number; by_status: Count[] }
  registration?: { by_status: Count[] }
  results?: { sheets_by_status: Count[]; grades: Count[]; pass_rate: number | null; mean_gpa: number | null }
  planning?: { programmes: number; courses: number; curricula_published: number; offerings: number; offerings_staffed: number; workload: { staff_no: string; name: string; courses: number; units: number }[] }
  staff?: { total: number; by_category: Count[]; by_status: Count[] }
  graduation?: { candidates_by_status: Count[]; by_class: Count[] }
}
type Check = { name: string; status: 'ok' | 'warn' | 'fail'; detail: string }

/** Horizontal bars for counts. */
export function CountBars({ rows, empty = 'Nothing recorded yet.', format = label }: { rows: Count[] | undefined; empty?: string; format?: (s: string) => string }) {
  if (!rows?.length) return <p className="text-sm text-muted">{empty}</p>
  const max = Math.max(...rows.map(r => r.count), 1)
  return (
    <ul className="space-y-2">
      {rows.map(r => (
        <li key={r.label} className="grid grid-cols-[9rem_1fr_auto] items-center gap-3 text-sm">
          <span className="truncate" title={format(r.label)}>{format(r.label)}</span>
          <span className="h-2 rounded bg-canvas"><span className="block h-2 rounded bg-brand" style={{ width: `${Math.max((r.count / max) * 100, 1)}%` }} /></span>
          <span className="tabular-nums">{r.count.toLocaleString()}</span>
        </li>
      ))}
    </ul>
  )
}

const sum = (rows: Count[] | undefined, pick?: (l: string) => boolean) => (rows ?? []).filter(r => !pick || pick(r.label)).reduce((a, r) => a + r.count, 0)
const asIs = (s: string) => s

/** The figures a user may see, computed by the API within their reporting scope. */
export function OverviewSections({ d }: { d: Overview }) {
  return (
    <div className="space-y-6">
      <p className="text-sm text-muted">{d.scope}{d.session ? `, ${d.session.name} session` : ''}.</p>
      {d.students && (
        <>
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Stat label="Students" value={d.students.total.toLocaleString()} hint={`${d.students.active.toLocaleString()} active`} />
            <Stat label="New this session" value={d.students.new ?? '–'} />
            <Stat label="Graduated" value={d.students.graduated.toLocaleString()} />
            {d.results && <Stat label="Pass rate" value={d.results.pass_rate === null ? '–' : `${d.results.pass_rate}%`} hint={d.results.mean_gpa === null ? 'No graded results yet' : `Mean grade point ${d.results.mean_gpa.toFixed(2)}`} />}
          </div>
          <div className="grid gap-6 lg:grid-cols-2">
            <Card title="Students by faculty"><CountBars rows={d.students.by_faculty} format={asIs} /></Card>
            <Card title="Students by level"><CountBars rows={d.students.by_level} format={l => `${l} level`} /></Card>
            <Card title="Students by programme"><CountBars rows={d.students.by_programme.slice(0, 10)} format={asIs} /></Card>
            <Card title="Students by status"><CountBars rows={d.students.by_status} /></Card>
            <Card title="Admission category"><CountBars rows={d.students.by_category} format={asIs} /></Card>
          </div>
        </>
      )}
      <div className="grid gap-6 lg:grid-cols-2">
        {d.admissions && (
          <Card title="Admissions this session">
            <div className="mb-3 grid grid-cols-4 gap-2 text-center text-sm">
              {[['Applied', d.admissions.applications], ['Offered', d.admissions.offers], ['Accepted', d.admissions.accepted], ['Matriculated', d.admissions.matriculated]].map(([k, v]) => <div key={k}><b className="block text-lg">{v}</b><span className="text-xs text-muted">{k}</span></div>)}
            </div>
            <CountBars rows={d.admissions.by_status} />
          </Card>
        )}
        {d.registration && <Card title="Course registration this session"><CountBars rows={d.registration.by_status} empty="No registrations yet." /></Card>}
        {d.results && (
          <>
            <Card title="Result sheets"><CountBars rows={d.results.sheets_by_status} empty="No result sheets yet." /></Card>
            <Card title="Grade distribution"><CountBars rows={d.results.grades} format={asIs} empty="No grades recorded yet." /></Card>
          </>
        )}
        {d.planning && (
          <Card title="Academic planning">
            <p className="mb-3 text-sm">{d.planning.programmes} active programmes · {d.planning.courses} courses · {d.planning.curricula_published} published curricula · {d.planning.offerings_staffed} of {d.planning.offerings} offerings have a lecturer</p>
            {d.planning.workload.length ? (
              <table className="min-w-full text-sm"><thead><tr className="text-left text-xs uppercase text-muted"><th>Highest teaching load</th><th>Courses</th><th>Units</th></tr></thead>
                <tbody>{d.planning.workload.map(w => <tr key={w.staff_no}><td>{w.name}</td><td>{w.courses}</td><td>{w.units}</td></tr>)}</tbody></table>
            ) : <p className="text-sm text-muted">No lecturers allocated this session.</p>}
          </Card>
        )}
        {d.staff && <Card title={`Staff in post: ${d.staff.total}`}><CountBars rows={d.staff.by_category} /></Card>}
        {d.graduation && (
          <>
            <Card title="Graduation this session"><CountBars rows={d.graduation.candidates_by_status} empty="Nobody nominated yet." /></Card>
            <Card title={`Degrees awarded: ${sum(d.graduation.by_class)}`}><CountBars rows={d.graduation.by_class} format={asIs} empty="No degrees awarded this session." /></Card>
          </>
        )}
      </div>
    </div>
  )
}

export function InstitutionDashboardPage() {
  const sessions = useSessions()
  const [session, setSession] = useState('')
  const q = useOverview(true, session)
  return (
    <>
      <PageHeader title="Institution dashboard" description="Counts are computed from live records, limited to the units you report on." actions={
        <div className="flex items-end gap-2">
          <SelectField label="Session" value={session} onChange={e => setSession(e.target.value)}><option value="">Current session</option>{sessions.data?.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</SelectField>
          <Button variant="ghost" onClick={() => window.print()}>Print</Button>
        </div>} />
      <ErrorNotice error={q.error} />
      {q.data ? <OverviewSections d={q.data} /> : q.isLoading && <Spinner />}
      <p className="mt-6 text-sm"><Link className="text-brand" to="/reports">Detailed reports and exports</Link></p>
    </>
  )
}

export function ReportsPage() {
  const q = useQuery({ queryKey: ['reports'], queryFn: () => api<{ data: ReportDef[] }>('/reports').then(r => r.data) })
  return (
    <>
      <PageHeader title="Reports" description="Each report shows only records within your scope. Exports are recorded in the audit log." actions={<Link className="text-sm text-brand" to="/insights">Institution dashboard</Link>} />
      <ErrorNotice error={q.error} />
      {q.isLoading ? <Spinner /> : (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {q.data?.map(r => (
            <Link key={r.key} to={`/reports/${r.key}`} className="rounded-lg border border-line bg-surface p-4 hover:border-brand">
              <b className="text-sm">{r.title}</b><p className="mt-1 text-xs text-muted">{r.description}</p>
            </Link>
          ))}
          {!q.data?.length && <p className="text-sm text-muted">You do not have access to any reports.</p>}
        </div>
      )}
    </>
  )
}

const EMPTY = { q: '', session: '', faculty: '', department: '', programme: '', level: '', status: '' }

export function ReportPage() {
  const { key } = useParams()
  const defs = useQuery({ queryKey: ['reports'], queryFn: () => api<{ data: ReportDef[] }>('/reports').then(r => r.data) })
  const sessions = useSessions()
  const units = useAcademicUnits()
  const programmes = useQuery({ queryKey: ['programmes', ''], queryFn: () => api<{ data: Programme[] }>('/programmes').then(r => r.data) })
  const [f, setF] = useState(EMPTY)
  const [page, setPage] = useState(1)
  const [exporting, setExporting] = useState('')
  const [exportError, setExportError] = useState<unknown>(null)
  const rows = useQuery({ queryKey: ['report', key, f, page], queryFn: () => api<ReportPage>(`/reports/${key}${qs({ ...f, page })}`) })
  const def = defs.data?.find(d => d.key === key)
  const set = (k: keyof typeof EMPTY, v: string) => { setF({ ...f, [k]: v }); setPage(1) }
  const has = (k: string) => def?.filters.includes(k)
  const exportAs = async (format: 'csv' | 'xlsx') => {
    setExporting(format); setExportError(null)
    try { await download(`/reports/${key}${qs({ ...f, format })}`, `${key}.${format}`) } catch (e) { setExportError(e) } finally { setExporting('') }
  }
  const columns = rows.data?.columns ?? def?.columns ?? {}
  const faculties = units.data?.filter(u => u.type?.code !== 'department') ?? []
  const departments = units.data?.filter(u => u.type?.code === 'department' && (!f.faculty || u.parent_id === f.faculty)) ?? []

  return (
    <>
      <PageHeader title={def?.title ?? 'Report'} description={def?.description} actions={
        <div className="flex gap-2 print:hidden">
          {def?.can_export && <><Button variant="secondary" busy={exporting === 'csv'} onClick={() => exportAs('csv')}>Export CSV</Button><Button variant="secondary" busy={exporting === 'xlsx'} onClick={() => exportAs('xlsx')}>Export Excel</Button></>}
          <Button variant="ghost" onClick={() => window.print()}>Print or save as PDF</Button>
        </div>} />
      <Card>
        <div className="mb-3 grid gap-3 sm:grid-cols-3 lg:grid-cols-4 print:hidden">
          {has('q') && <TextField label="Search" value={f.q} onChange={e => set('q', e.target.value)} />}
          {has('session') && <SelectField label="Session" value={f.session} onChange={e => set('session', e.target.value)}><option value="">Any</option>{sessions.data?.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</SelectField>}
          {has('faculty') && <SelectField label="Faculty or college" value={f.faculty} onChange={e => setF({ ...f, faculty: e.target.value, department: '' })}><option value="">Any</option>{faculties.map(u => <option key={u.id} value={u.id}>{u.name}</option>)}</SelectField>}
          {has('department') && <SelectField label="Department" value={f.department} onChange={e => set('department', e.target.value)}><option value="">Any</option>{departments.map(u => <option key={u.id} value={u.id}>{u.name}</option>)}</SelectField>}
          {has('programme') && <SelectField label="Programme" value={f.programme} onChange={e => set('programme', e.target.value)}><option value="">Any</option>{programmes.data?.map(p => <option key={p.id} value={p.id}>{p.code}: {p.name}</option>)}</SelectField>}
          {has('level') && <SelectField label="Level" value={f.level} onChange={e => set('level', e.target.value)}><option value="">Any</option>{LEVELS.map(l => <option key={l} value={l}>{l}</option>)}</SelectField>}
          {has('status') && <TextField label="Status" placeholder="e.g. active" value={f.status} onChange={e => set('status', e.target.value)} />}
        </div>
        <ErrorNotice error={rows.error ?? exportError} />
        {rows.data && <p className="mb-2 text-xs text-muted">{rows.data.meta.total.toLocaleString()} rows · printed {formatDate(new Date().toISOString(), true)}</p>}
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead><tr className="border-b border-line text-left text-xs uppercase text-muted">{Object.entries(columns).map(([k, h]) => <th key={k} className="py-2 pr-3">{h}</th>)}</tr></thead>
            <tbody>
              {rows.data?.data.map((r, i) => (
                <tr key={i} className="border-b border-line last:border-0">
                  {Object.keys(columns).map(k => <td key={k} className="py-1.5 pr-3">{k === 'status' && r[k] ? <StatusBadge status={String(r[k])} /> : typeof r[k] === 'boolean' ? (r[k] ? 'Yes' : 'No') : String(r[k] ?? '')}</td>)}
                </tr>
              ))}
            </tbody>
          </table>
          {rows.isLoading && <Spinner />}
          {rows.data && !rows.data.data.length && <p className="py-4 text-sm text-muted">No records match these filters.</p>}
        </div>
        {rows.data && rows.data.meta.last_page > 1 && <div className="mt-3 flex items-center gap-2 text-sm print:hidden"><Button variant="ghost" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button><span>Page {page} of {rows.data.meta.last_page}</span><Button variant="ghost" disabled={page >= rows.data.meta.last_page} onClick={() => setPage(page + 1)}>Next</Button></div>}
      </Card>
    </>
  )
}

export function SystemHealthPage() {
  const q = useQuery({ queryKey: ['system-health'], refetchInterval: 60_000, queryFn: () => api<{ data: { status: string; checks: Check[]; checked_at: string; version: string | null } }>('/system/health').then(r => r.data) })
  return (
    <>
      <PageHeader title="System health" description="Live checks of the database, background jobs, scheduler, storage, backups, email and integrations." actions={<Button variant="ghost" busy={q.isFetching} onClick={() => q.refetch()}>Check again</Button>} />
      <ErrorNotice error={q.error} />
      {q.data ? (
        <Card title={`Overall: ${q.data.status === 'ok' ? 'healthy' : q.data.status === 'warn' ? 'needs attention' : 'failing'}`}>
          <ul className="divide-y divide-line text-sm">
            {q.data.checks.map(c => <li key={c.name} className="flex items-start justify-between gap-3 py-2"><span><b>{c.name}</b><span className="block text-muted">{c.detail}</span></span><StatusBadge status={c.status} /></li>)}
          </ul>
          <p className="mt-3 text-xs text-muted">Checked {formatDate(q.data.checked_at, true)}{q.data.version ? ` · version ${q.data.version}` : ''}</p>
        </Card>
      ) : q.isLoading && <Spinner />}
    </>
  )
}
