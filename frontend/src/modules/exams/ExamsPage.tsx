import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, PageHeader, SelectField, Spinner, StatusBadge, TextField } from '../../design-system'
import { api, qs } from '../../lib/api'
import type { Paginated, StaffMember } from '../../lib/types'
import { useMutate } from '../../lib/useMutate'
import { useSessions } from '../academic/shared'

type Paper = {
  id: string
  status: 'draft' | 'published'
  offering_id: string
  code: string
  title: string
  starts_at: string
  ends_at: string
  notes: string | null
  venue: { id: number; name: string; capacity: number }
  invigilators: { id: number; role: string; name: string | null; staff_no: string | null }[]
}
type Venue = { id: number; code: string; name: string; capacity: number; active: boolean; org_unit: string | null }
type Timetable = {
  semester: { id: number; name: string; session: string; starts_on: string; ends_on: string }
  papers: Paper[]
  unscheduled: { offering_id: string; code: string; title: string; group: string; students: number }[]
}

const when = (p: Paper) => {
  const s = new Date(p.starts_at)
  const e = new Date(p.ends_at)
  return `${s.toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })}, ${s.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })} to ${e.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`
}
/** "2027-01-11T09:00" for a datetime-local input, in local time. */
const local = (iso: string) => { const d = new Date(iso); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 16) }

function Venues() {
  const { can } = useAuth()
  const venues = useQuery({ queryKey: ['exam-venues'], queryFn: () => api<{ data: Venue[] }>('/exam-venues').then(r => r.data) })
  const [form, setForm] = useState({ code: '', name: '', capacity: '' })
  const add = useMutate<object>('POST', '/exam-venues', [['exam-venues']])
  const toggle = useMutate<{ id: number; active: boolean }>('PATCH', b => `/exam-venues/${b.id}`, [['exam-venues']])
  return (
    <Card title="Venues">
      <ul className="mb-3 space-y-1 text-sm">
        {venues.data?.map(v => (
          <li key={v.id} className="flex justify-between gap-2"><span><b>{v.code}</b> {v.name} · seats {v.capacity}{!v.active && <span className="text-muted"> (not in use)</span>}</span>
            {can('exams.manage') && <button className="text-xs text-brand" onClick={() => toggle.mutate({ id: v.id, active: !v.active })}>{v.active ? 'Retire' : 'Reinstate'}</button>}</li>
        ))}
        {venues.data?.length === 0 && <li className="text-muted">No venues yet.</li>}
      </ul>
      {can('exams.manage') && (
        <form className="grid grid-cols-[5rem_1fr_5rem] gap-2" onSubmit={e => { e.preventDefault(); add.mutate({ ...form, capacity: Number(form.capacity) }, { onSuccess: () => setForm({ code: '', name: '', capacity: '' }) }) }}>
          <TextField label="Code" value={form.code} onChange={e => setForm({ ...form, code: e.target.value })} required />
          <TextField label="Name" value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} required />
          <TextField label="Seats" type="number" value={form.capacity} onChange={e => setForm({ ...form, capacity: e.target.value })} required />
          <div className="col-span-3">{add.error && <ErrorNotice error={add.error} />}<Button type="submit" variant="secondary" busy={add.isPending}>Add venue</Button></div>
        </form>
      )}
    </Card>
  )
}

function PaperForm({ semester, paper, offering, onDone }: { semester: number; paper?: Paper; offering?: string; onDone: () => void }) {
  const venues = useQuery({ queryKey: ['exam-venues'], queryFn: () => api<{ data: Venue[] }>('/exam-venues').then(r => r.data) })
  const [form, setForm] = useState({ venue_id: String(paper?.venue.id ?? ''), starts_at: paper ? local(paper.starts_at) : '', ends_at: paper ? local(paper.ends_at) : '', notes: paper?.notes ?? '' })
  const save = useMutate<object>(paper ? 'PATCH' : 'POST', paper ? `/exams/${paper.id}` : '/exams', [['exam-timetable', String(semester)]])
  return (
    <form className="grid gap-2 rounded-md border border-line p-3 sm:grid-cols-4" onSubmit={e => {
      e.preventDefault()
      save.mutate({ ...(paper ? {} : { offering_id: offering }), venue_id: Number(form.venue_id), starts_at: form.starts_at.replace('T', ' '), ends_at: form.ends_at.replace('T', ' '), notes: form.notes || null }, { onSuccess: onDone })
    }}>
      <SelectField label="Venue" value={form.venue_id} onChange={e => setForm({ ...form, venue_id: e.target.value })} required>
        <option value="">Choose</option>{venues.data?.filter(v => v.active).map(v => <option key={v.id} value={v.id}>{v.name} ({v.capacity})</option>)}
      </SelectField>
      <TextField label="Starts" type="datetime-local" value={form.starts_at} onChange={e => setForm({ ...form, starts_at: e.target.value })} required />
      <TextField label="Ends" type="datetime-local" value={form.ends_at} onChange={e => setForm({ ...form, ends_at: e.target.value })} required />
      <TextField label="Notes" value={form.notes} onChange={e => setForm({ ...form, notes: e.target.value })} />
      {save.error && <div className="sm:col-span-4"><ErrorNotice error={save.error} /></div>}
      <div className="flex gap-2 sm:col-span-4"><Button type="submit" busy={save.isPending}>{paper ? 'Reschedule' : 'Schedule paper'}</Button><Button type="button" variant="ghost" onClick={onDone}>Cancel</Button></div>
    </form>
  )
}

function Invigilators({ paper, semester }: { paper: Paper; semester: number }) {
  const [q, setQ] = useState('')
  const [role, setRole] = useState('invigilator')
  const key = [['exam-timetable', String(semester)]]
  const found = useQuery({ queryKey: ['staff', { q }], queryFn: () => api<Paginated<StaffMember>>(`/staff${qs({ q, status: 'active' })}`).then(r => r.data), enabled: q.length >= 2 })
  const add = useMutate<{ staff_id: string; role: string }>('POST', `/exams/${paper.id}/invigilators`, key)
  const remove = useMutate<{ id: number }>('DELETE', b => `/exams/${paper.id}/invigilators/${b.id}`, key)
  return (
    <div className="mt-2 space-y-2 rounded-md bg-canvas p-3 text-sm">
      <ul>{paper.invigilators.map(i => <li key={i.id}>{i.name} <span className="text-muted">{i.staff_no} · {i.role}</span> <button className="ml-2 text-xs text-bad" onClick={() => remove.mutate({ id: i.id })}>Remove</button></li>)}</ul>
      <div className="grid gap-2 sm:grid-cols-[1fr_10rem]">
        <TextField label="Find staff" placeholder="Name or staff no" value={q} onChange={e => setQ(e.target.value)} />
        <SelectField label="Role" value={role} onChange={e => setRole(e.target.value)}><option value="invigilator">Invigilator</option><option value="chief">Chief invigilator</option></SelectField>
      </div>
      {found.data?.slice(0, 6).map(s => <button key={s.id} className="mr-2 rounded border border-line bg-surface px-2 py-1 text-xs" onClick={() => add.mutate({ staff_id: s.id, role }, { onSuccess: () => setQ('') })}>{s.person?.full_name ?? s.staff_no} ({s.staff_no})</button>)}
      {(add.error || remove.error) && <ErrorNotice error={add.error ?? remove.error} />}
    </div>
  )
}

/** The examination timetable for a semester: schedule each course once, with clash checks done by the server. */
export function ExamsPage() {
  const { can } = useAuth()
  const manage = can('exams.manage')
  const sessions = useSessions()
  const semesters = sessions.data?.flatMap(s => s.semesters.map(m => ({ id: m.id, label: `${s.name}, ${m.name}`, current: s.is_current }))) ?? []
  const [picked, setPicked] = useState('')
  const semester = picked || String(semesters.find(s => s.current)?.id ?? semesters[0]?.id ?? '')
  const key = ['exam-timetable', semester]
  const t = useQuery({ queryKey: key, queryFn: () => api<{ data: Timetable }>(`/semesters/${semester}/exams`).then(r => r.data), enabled: !!semester })
  const [open, setOpen] = useState('')
  const publish = useMutate<object, { data: { published: number } }>('POST', `/semesters/${semester}/exams/publish`, [key])
  const remove = useMutate<{ id: string }>('DELETE', b => `/exams/${b.id}`, [key])
  const drafts = t.data?.papers.filter(p => p.status === 'draft').length ?? 0

  return (
    <>
      <PageHeader title="Examination timetable" description="One paper per course. The timetable refuses a venue that is booked or too small, a student with two papers at once, and an invigilator in two places." />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Card actions={manage && drafts > 0 ? <Button busy={publish.isPending} onClick={() => publish.mutate({})}>Publish {drafts} draft paper(s)</Button> : undefined}>
            <div className="max-w-sm"><SelectField label="Semester" value={semester} onChange={e => setPicked(e.target.value)}>{semesters.map(s => <option key={s.id} value={s.id}>{s.label}</option>)}</SelectField></div>
            {publish.data && <p role="status" className="mt-3 text-sm text-ok">{publish.data.data.published} paper(s) published to students and invigilators.</p>}
            {(publish.error || remove.error) && <ErrorNotice error={publish.error ?? remove.error} />}
          </Card>
          {t.isLoading && <Spinner />}
          {t.error && <ErrorNotice error={t.error} />}
          {t.data && (
            <>
              <Card title={`Papers (${t.data.papers.length})`}>
                {t.data.papers.length === 0 && <p className="text-sm text-muted">Nothing scheduled yet.</p>}
                <ul className="divide-y divide-line">
                  {t.data.papers.map(p => (
                    <li key={p.id} className="py-3 text-sm">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <span><b>{p.code}</b> {p.title}<span className="block text-muted">{when(p)} · {p.venue.name}{p.invigilators.length > 0 && ` · ${p.invigilators.length} invigilator(s)`}</span></span>
                        <span className="flex items-center gap-3"><StatusBadge status={p.status} />
                          <Link className="text-xs text-brand" to={`/exams/${p.id}/attendance`}>Attendance list</Link>
                          {manage && <button className="text-xs text-brand" onClick={() => setOpen(open === `edit:${p.id}` ? '' : `edit:${p.id}`)}>Reschedule</button>}
                          {manage && <button className="text-xs text-brand" onClick={() => setOpen(open === `inv:${p.id}` ? '' : `inv:${p.id}`)}>Invigilators</button>}
                          {manage && p.status === 'draft' && <button className="text-xs text-bad" onClick={() => remove.mutate({ id: p.id })}>Remove</button>}</span>
                      </div>
                      {open === `edit:${p.id}` && <div className="mt-2"><PaperForm semester={Number(semester)} paper={p} onDone={() => setOpen('')} /></div>}
                      {open === `inv:${p.id}` && <Invigilators paper={p} semester={Number(semester)} />}
                    </li>
                  ))}
                </ul>
              </Card>
              <Card title={`Not yet scheduled (${t.data.unscheduled.length})`}>
                <p className="mb-2 text-xs text-muted">Published offerings without a paper. The paper must fall within {t.data.semester.starts_on} to {t.data.semester.ends_on}.</p>
                <ul className="divide-y divide-line">
                  {t.data.unscheduled.map(o => (
                    <li key={o.offering_id} className="py-2 text-sm">
                      <div className="flex justify-between"><span><b>{o.code}</b> ({o.group}) {o.title} <span className="text-muted">· {o.students} registered</span></span>
                        {manage && <button className="text-xs text-brand" onClick={() => setOpen(open === `new:${o.offering_id}` ? '' : `new:${o.offering_id}`)}>Schedule</button>}</div>
                      {open === `new:${o.offering_id}` && <div className="mt-2"><PaperForm semester={Number(semester)} offering={o.offering_id} onDone={() => setOpen('')} /></div>}
                    </li>
                  ))}
                </ul>
              </Card>
            </>
          )}
        </div>
        <Venues />
      </div>
    </>
  )
}

/** Printable list of students registered on the course, for signing in at the venue. */
export function AttendancePage() {
  const { id } = useParams()
  const q = useQuery({ queryKey: ['exam-attendance', id], queryFn: () => api<{ data: Paper & { students: { matric_no: string; name: string }[] } }>(`/exams/${id}/attendance`).then(r => r.data) })
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  const p = q.data
  return (
    <>
      <PageHeader title={`Attendance: ${p.code}`} description={`${p.title} · ${when(p)} · ${p.venue.name}`} actions={<><button className="text-sm text-brand" onClick={() => window.print()}>Print</button><Link className="text-sm text-brand" to="/exams">Timetable</Link></>} />
      <Card>
        <table className="min-w-full text-sm">
          <thead><tr className="border-b border-line text-left text-xs uppercase text-muted"><th className="py-2">#</th><th>Matric no</th><th>Name</th><th>Signature</th><th>Script no</th></tr></thead>
          <tbody>{p.students.map((s, i) => <tr key={s.matric_no} className="border-b border-line"><td className="py-3">{i + 1}</td><td className="font-mono">{s.matric_no}</td><td>{s.name}</td><td /><td /></tr>)}</tbody>
        </table>
        <p className="mt-3 text-xs text-muted">{p.students.length} student(s) registered. Chief invigilator: {p.invigilators.find(i => i.role === 'chief')?.name ?? 'not assigned'}.</p>
      </Card>
    </>
  )
}

/** Published papers for the signed-in student, and invigilation duties for staff. */
export function MyExamsPage() {
  const q = useQuery({ queryKey: ['my-exams'], queryFn: () => api<{ data: { papers: Paper[]; duties: Paper[] } }>('/my/exams').then(r => r.data) })
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  const columns = [
    { key: 'c', header: 'Course', render: (p: Paper) => <span><b>{p.code}</b><span className="block text-xs text-muted">{p.title}</span></span> },
    { key: 'w', header: 'When', render: (p: Paper) => when(p) },
    { key: 'v', header: 'Venue', render: (p: Paper) => p.venue.name },
  ]
  return (
    <>
      <PageHeader title="My examinations" description="Papers appear once the examinations office publishes the timetable." actions={<button className="text-sm text-brand" onClick={() => window.print()}>Print</button>} />
      <div className="space-y-6">
        <Card title="Papers you sit"><DataTable rows={q.data.papers} rowKey={p => p.id} empty="No published papers for your registered courses yet." columns={columns} /></Card>
        {q.data.duties.length > 0 && <Card title="Invigilation duties"><DataTable rows={q.data.duties} rowKey={p => p.id} columns={columns} /></Card>}
      </div>
    </>
  )
}
