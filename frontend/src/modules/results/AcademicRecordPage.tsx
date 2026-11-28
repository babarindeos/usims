import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, ErrorNotice, formatDate, PageHeader, SelectField, Spinner, Stat, StatusBadge, TextAreaField } from '../../design-system'
import { api } from '../../lib/api'
import { useMutate } from '../../lib/useMutate'
import type { AcademicSummary, CourseResult } from './types'
import { GraduationAndTranscripts } from '../graduation/TranscriptPages'

const STANDING_TONE: Record<string, string> = { good: 'text-ok', probation: 'text-warn', withdrawal: 'text-bad' }

/** GPA, CGPA, standing and the semester-by-semester transcript, shared by the student and staff views. */
function Record({ data, onAmend }: { data: AcademicSummary; onAmend?: (course: CourseResult) => void }) {
  return (
    <div className="space-y-6">
      <div className="grid gap-4 sm:grid-cols-4">
        <Stat label="CGPA" value={data.cgpa?.toFixed(2) ?? '–'} />
        <Stat label="Units earned" value={data.units_earned} hint={`${data.units_attempted} attempted`} />
        <Stat label="Standing" value={<span className={STANDING_TONE[data.standing.status] ?? ''}>{data.standing.label}</span>} />
        <Stat label="Graduation" value={data.graduation.eligible ? 'Requirements met' : 'Not yet eligible'} hint={data.graduation.units_required ? `${data.graduation.units_earned} of ${data.graduation.units_required} units` : undefined} />
      </div>
      {data.semesters.length === 0 && <Card><p className="text-sm text-muted">No results have been released yet. Results appear here once senate approves them and the results office publishes them.</p></Card>}
      {data.semesters.map(s => (
        <Card key={s.semester_id} title={`${s.session}, ${s.semester}`} actions={<span className="text-sm">GPA <b>{s.gpa?.toFixed(2) ?? '–'}</b> · CGPA <b>{s.cgpa?.toFixed(2) ?? '–'}</b></span>}>
          <table className="min-w-full text-sm">
            <thead><tr className="border-b border-line text-left text-xs uppercase tracking-wide text-muted"><th className="py-2">Course</th><th>Units</th><th>Score</th><th>Grade</th><th>Points</th><th /></tr></thead>
            <tbody>
              {s.courses.map(c => (
                <tr key={c.id} className="border-b border-line last:border-0">
                  <td className="py-2">{c.code}<span className="block text-xs text-muted">{c.title}</span></td>
                  <td className="tabular-nums">{c.units}</td>
                  <td className="tabular-nums">{c.total ?? '–'}{c.remark && <span className="ml-1 text-xs text-muted">({c.remark})</span>}</td>
                  <td className={c.passed === false ? 'font-medium text-bad' : 'font-medium'}>{c.grade}</td>
                  <td className="tabular-nums">{c.point ?? '–'}</td>
                  <td className="text-right text-xs text-muted">
                    {c.version > 1 && <span className="mr-2">Amended (v{c.version})</span>}
                    {onAmend && !c.published && <span className="mr-2">Not published</span>}
                    {onAmend && <button className="text-brand" onClick={() => onAmend(c)}>Request amendment</button>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          <p className="mt-2 text-xs text-muted">{s.units_earned} of {s.units_attempted} units earned this semester.</p>
        </Card>
      ))}
      <div className="grid gap-6 lg:grid-cols-2">
        <Card title="Courses to carry over">
          {data.failed.length === 0 ? <p className="text-sm text-muted">None.</p> : <ul className="text-sm">{data.failed.map(f => <li key={f.code}><b>{f.code}</b> {f.title}</li>)}</ul>}
        </Card>
        <Card title="Graduation check">
          {data.graduation.eligible ? <p className="text-sm text-ok">All curriculum requirements are met.</p> : <ul className="list-disc pl-5 text-sm">{data.graduation.reasons.map(r => <li key={r}>{r}</li>)}</ul>}
          {data.outstanding.length > 0 && <p className="mt-2 text-sm">Outstanding from earlier levels: {data.outstanding.map(o => o.code).join(', ')}</p>}
        </Card>
      </div>
    </div>
  )
}

export function MyResultsPage() {
  const q = useQuery({ queryKey: ['my-results'], queryFn: () => api<{ data: AcademicSummary }>('/my/results').then(r => r.data) })
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  return (
    <>
      <PageHeader title="My results" description={`${q.data.student.matric_no} · ${q.data.student.programme}, ${q.data.student.level} level`} actions={<button className="text-sm text-brand" onClick={() => window.print()}>Print</button>} />
      <Record data={q.data} />
    </>
  )
}

function AmendForm({ studentId, course, components, onDone }: { studentId: string; course: CourseResult; components: { code: string; name: string; max: number }[]; onDone: () => void }) {
  const [scores, setScores] = useState<Record<string, string>>(() => Object.fromEntries(components.map(c => [c.code, course.scores?.[c.code] === undefined ? '' : String(course.scores[c.code])])))
  const [remark, setRemark] = useState(course.remark ?? '')
  const [reason, setReason] = useState('')
  const send = useMutate<{ scores: Record<string, number>; remark: string | null; reason: string }>('POST', `/student-results/${course.id}/amendments`, [['academic-record', studentId]])
  return (
    <Card title={`Amend ${course.code} (now ${course.grade}, ${course.total ?? 'no total'})`} actions={<button className="text-sm text-brand" onClick={onDone}>Cancel</button>}>
      <form className="space-y-3" onSubmit={e => {
        e.preventDefault()
        send.mutate({ scores: Object.fromEntries(Object.entries(scores).filter(([, v]) => v !== '').map(([k, v]) => [k, Number(v)])), remark: remark || null, reason }, { onSuccess: onDone })
      }}>
        <div className="flex flex-wrap gap-3">
          {components.map(c => (
            <label key={c.code} className="text-sm">{c.name} /{c.max}
              <input className="mt-1 block w-20 rounded border border-line px-2 py-1" inputMode="decimal" value={scores[c.code]} onChange={e => setScores({ ...scores, [c.code]: e.target.value })} />
            </label>
          ))}
          <SelectField label="Remark" value={remark} onChange={e => setRemark(e.target.value)}>
            <option value="">None</option><option value="absent">Absent</option><option value="incomplete">Incomplete</option>
          </SelectField>
        </div>
        <TextAreaField label="Reason (kept on the record)" value={reason} onChange={e => setReason(e.target.value)} required minLength={10} />
        {send.error && <ErrorNotice error={send.error} />}
        <Button type="submit" busy={send.isPending}>Send for approval</Button>
      </form>
    </Card>
  )
}

/** Staff view: every approved result (published or not), earlier versions and amendments. */
export function StudentAcademicRecordPage() {
  const { id } = useParams()
  const { can } = useAuth()
  const q = useQuery({ queryKey: ['academic-record', id], queryFn: () => api<{ data: AcademicSummary }>(`/students/${id}/academic-record`).then(r => r.data) })
  const [amending, setAmending] = useState<CourseResult | null>(null)
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  const d = q.data
  return (
    <>
      <PageHeader title={`Academic record: ${d.student.name}`} description={`${d.student.matric_no} · ${d.student.programme}, ${d.student.level} level`} actions={<><StatusBadge status={d.student.status} /><Link className="text-sm text-brand" to={`/students/${d.student.id}`}>Student record</Link></>} />
      {amending && <div className="mb-6"><AmendForm key={amending.id} studentId={id!} course={amending} components={d.components?.[amending.id] ?? []} onDone={() => setAmending(null)} /></div>}
      <Record data={d} onAmend={can('results.amend') ? setAmending : undefined} />
      <div className="mt-6"><GraduationAndTranscripts studentId={d.student.id} /></div>
      <div className="mt-6 grid gap-6 lg:grid-cols-2">
        <Card title="Amendments">
          {!d.amendments?.length ? <p className="text-sm text-muted">None.</p> : (
            <ul className="space-y-2 text-sm">
              {d.amendments.map(a => (
                <li key={a.id}><b>{a.course}</b> from {a.from.grade} <StatusBadge status={a.status} /> <span className="text-muted">{formatDate(a.requested_at)}</span>
                  {a.workflow && <Link className="ml-2 text-brand" to={`/approvals/${a.workflow.id}`}>{a.workflow.reference}</Link>}
                  <span className="block text-muted">{a.reason}</span></li>
              ))}
            </ul>
          )}
        </Card>
        <Card title="Earlier versions">
          {!d.history?.length ? <p className="text-sm text-muted">None. No result has been amended.</p> : (
            <ul className="space-y-1 text-sm">{d.history.map(h => <li key={`${h.code}-${h.version}`}>{h.code} v{h.version}: {h.grade} ({h.total ?? '–'}), replaced {formatDate(h.superseded_at)}</li>)}</ul>
          )}
        </Card>
      </div>
    </>
  )
}
