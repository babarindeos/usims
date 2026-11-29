import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, ErrorNotice, formatDate, PageHeader, Spinner, StatusBadge, TextField } from '../../design-system'
import { api } from '../../lib/api'
import { useMutate } from '../../lib/useMutate'
import { Checks } from './GraduationPages'
import type { Eligibility, Transcript } from './types'

const verifyUrl = (code: string) => `${window.location.origin}/verify/${code}`

/** On the staff academic record: graduation readiness and official transcripts. */
export function GraduationAndTranscripts({ studentId }: { studentId: string }) {
  const { can } = useAuth()
  const eligibility = useQuery({ queryKey: ['graduation-eligibility', studentId], queryFn: () => api<{ data: Eligibility }>(`/students/${studentId}/graduation-eligibility`).then(r => r.data), enabled: can('graduation.view') })
  const transcripts = useQuery({ queryKey: ['transcripts', studentId], queryFn: () => api<{ data: Transcript[] }>(`/students/${studentId}/transcripts`).then(r => r.data), enabled: can('transcripts.issue') })
  const [form, setForm] = useState({ purpose: '', recipient: '' })
  const issue = useMutate<typeof form, { data: Transcript }>('POST', `/students/${studentId}/transcripts`, [['transcripts', studentId]])
  return (
    <div className="mt-6 grid gap-6 lg:grid-cols-2">
      {can('graduation.view') && (
        <Card title="Graduation readiness" actions={eligibility.data?.candidate ? <Link className="text-sm text-brand" to={`/graduation/candidates/${eligibility.data.candidate.id}`}>Candidate record</Link> : undefined}>
          {eligibility.isLoading ? <Spinner /> : eligibility.data ? (
            <>
              <p className="mb-2 text-sm">{eligibility.data.eligible ? <span className="text-ok">Meets every requirement</span> : 'Not yet eligible'}{eligibility.data.degree_class && <> · projected class: <b>{eligibility.data.degree_class}</b></>}</p>
              <Checks checks={eligibility.data.checks} />
            </>
          ) : <ErrorNotice error={eligibility.error} />}
        </Card>
      )}
      {can('transcripts.issue') && (
        <Card title="Official transcripts">
          <form className="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end" onSubmit={e => { e.preventDefault(); issue.mutate(form, { onSuccess: () => setForm({ purpose: '', recipient: '' }) }) }}>
            <TextField label="Purpose" value={form.purpose} onChange={e => setForm({ ...form, purpose: e.target.value })} />
            <TextField label="Recipient" value={form.recipient} onChange={e => setForm({ ...form, recipient: e.target.value })} />
            <Button type="submit" busy={issue.isPending}>Issue</Button>
          </form>
          {issue.error && <div className="mt-2"><ErrorNotice error={issue.error} /></div>}
          <p className="mt-2 text-xs text-muted">A transcript holds published results as they stand when issued, and carries a code anyone can check at {window.location.origin}/verify.</p>
          <ul className="mt-3 divide-y divide-line text-sm">
            {transcripts.data?.map(t => (
              <li key={t.id} className="flex justify-between gap-2 py-2">
                <span><Link className="font-mono text-brand" to={`/transcripts/${t.id}`}>{t.verification_code}</Link> <span className="text-muted">· {formatDate(t.issued_at)} · {t.recipient ?? t.purpose ?? 'no recipient'}</span></span>
                {t.revoked_at ? <StatusBadge status="revoked" /> : <StatusBadge status="valid" />}
              </li>
            ))}
            {transcripts.data?.length === 0 && <li className="py-2 text-muted">None issued.</li>}
          </ul>
        </Card>
      )}
    </div>
  )
}

/** The printable transcript, exactly as issued. */
export function TranscriptPage() {
  const { id } = useParams()
  const key = ['transcript', id!]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: Transcript }>(`/transcripts/${id}`).then(r => r.data) })
  const [reason, setReason] = useState('')
  const revoke = useMutate<{ reason: string }>('POST', `/transcripts/${id}/revoke`, [key])
  if (q.isLoading) return <Spinner />
  if (!q.data?.snapshot) return <ErrorNotice error={q.error} />
  const t = q.data
  const s = t.snapshot!
  return (
    <>
      <PageHeader title="Official transcript" description={`Issued ${formatDate(t.issued_at)} by ${t.issued_by ?? 'the Registry'}${t.recipient ? ` to ${t.recipient}` : ''}`} actions={<button className="text-sm text-brand" onClick={() => window.print()}>Print</button>} />
      {t.revoked_at && <p role="alert" className="mb-4 rounded-md border border-bad/30 bg-bad/5 px-3 py-2 text-sm text-bad">Revoked {formatDate(t.revoked_at)}: {t.revoked_reason}. This document is no longer valid.</p>}
      <Card>
        <dl className="mb-4 grid gap-2 text-sm sm:grid-cols-3">
          <div><dt className="text-xs uppercase text-muted">Name</dt><dd className="font-medium">{s.student.name}</dd></div>
          <div><dt className="text-xs uppercase text-muted">Matric no</dt><dd className="font-mono">{s.student.matric_no}</dd></div>
          <div><dt className="text-xs uppercase text-muted">Programme</dt><dd>{s.student.programme}</dd></div>
          <div><dt className="text-xs uppercase text-muted">Department</dt><dd>{s.student.department}</dd></div>
          <div><dt className="text-xs uppercase text-muted">Faculty</dt><dd>{s.student.faculty}</dd></div>
          <div><dt className="text-xs uppercase text-muted">Award</dt><dd>{s.award ? `${s.award.award}, ${s.award.class ?? 'unclassified'} (${formatDate(s.award.awarded_on)})` : 'Studies in progress'}</dd></div>
        </dl>
        {s.semesters.map(sem => (
          <div key={`${sem.session}-${sem.semester}`} className="mb-4 break-inside-avoid">
            <h3 className="mb-1 text-sm font-semibold">{sem.session}, {sem.semester} <span className="font-normal text-muted">· GPA {sem.gpa?.toFixed(2)} · CGPA {sem.cgpa?.toFixed(2)}</span></h3>
            <table className="min-w-full text-sm">
              <thead><tr className="border-b border-line text-left text-xs uppercase text-muted"><th className="py-1">Code</th><th>Title</th><th>Units</th><th>Score</th><th>Grade</th><th>Points</th></tr></thead>
              <tbody>{sem.courses.map(c => <tr key={c.code} className="border-b border-line"><td className="py-1">{c.code}</td><td>{c.title}</td><td>{c.units}</td><td>{c.total ?? '–'}</td><td>{c.grade}</td><td>{c.point}</td></tr>)}</tbody>
            </table>
          </div>
        ))}
        <p className="text-sm">Cumulative GPA <b>{s.cgpa?.toFixed(2)}</b> · {s.units_earned} of {s.units_attempted} units earned</p>
        <p className="mt-4 border-t border-line pt-3 text-xs text-muted">Verification code <b className="font-mono text-ink">{t.verification_code}</b>. Check this document at {verifyUrl(t.verification_code)}</p>
      </Card>
      {!t.revoked_at && (
        <Card title="Revoke" className="mt-6 print:hidden">
          <div className="flex gap-2"><TextField label="Reason" value={reason} onChange={e => setReason(e.target.value)} /><Button variant="danger" className="self-end" disabled={reason.trim().length < 5} busy={revoke.isPending} onClick={() => revoke.mutate({ reason })}>Revoke</Button></div>
          {revoke.error && <ErrorNotice error={revoke.error} />}
        </Card>
      )}
    </>
  )
}

type Verified = { valid: boolean; revoked_reason: string | null; name: string; matric_no: string; programme: string; cgpa: number | null; award: { award: string; class: string | null; award_no: string; awarded_on: string } | null; issued_at: string; recipient: string | null }

/** Public page, no sign-in: confirms a transcript code without showing grades. */
export function VerifyTranscriptPage() {
  const { code: initial } = useParams()
  const [code, setCode] = useState(initial ?? '')
  const [lookup, setLookup] = useState(initial ?? '')
  const q = useQuery({ queryKey: ['verify', lookup], queryFn: () => api<{ data: Verified }>(`/verify/transcripts/${encodeURIComponent(lookup)}`).then(r => r.data), enabled: !!lookup, retry: false })
  return (
    <div className="mx-auto max-w-xl p-6">
      <h1 className="mb-1 text-xl font-semibold">Verify a transcript</h1>
      <p className="mb-4 text-sm text-muted">Enter the code printed at the foot of the transcript.</p>
      <form className="mb-4 flex gap-2" onSubmit={e => { e.preventDefault(); setLookup(code.trim()) }}>
        <TextField label="Verification code" value={code} onChange={e => setCode(e.target.value)} placeholder="ABCD-EFGH-JKLM" />
        <Button type="submit" className="self-end">Check</Button>
      </form>
      {q.isLoading && <Spinner />}
      {q.error && <p role="alert" className="rounded-md border border-bad/30 bg-bad/5 px-3 py-2 text-sm text-bad">No transcript was issued with this code.</p>}
      {q.data && (
        <Card title={q.data.valid ? 'Genuine transcript' : 'Transcript withdrawn'}>
          {!q.data.valid && <p className="mb-2 text-sm text-bad">{q.data.revoked_reason}</p>}
          <dl className="grid gap-2 text-sm">
            <div><dt className="text-xs uppercase text-muted">Name</dt><dd>{q.data.name}</dd></div>
            <div><dt className="text-xs uppercase text-muted">Matric no</dt><dd className="font-mono">{q.data.matric_no}</dd></div>
            <div><dt className="text-xs uppercase text-muted">Programme</dt><dd>{q.data.programme}</dd></div>
            <div><dt className="text-xs uppercase text-muted">Cumulative GPA</dt><dd>{q.data.cgpa?.toFixed(2) ?? '–'}</dd></div>
            <div><dt className="text-xs uppercase text-muted">Award</dt><dd>{q.data.award ? `${q.data.award.award}, ${q.data.award.class ?? 'unclassified'}, ${formatDate(q.data.award.awarded_on)} (${q.data.award.award_no})` : 'No degree awarded at the time of issue'}</dd></div>
            <div><dt className="text-xs uppercase text-muted">Issued</dt><dd>{formatDate(q.data.issued_at)}{q.data.recipient && ` to ${q.data.recipient}`}</dd></div>
          </dl>
        </Card>
      )}
    </div>
  )
}

/** The student's own view: what is left before graduation, clearance and the award. */
export function MyGraduationPage() {
  const q = useQuery({ queryKey: ['my-graduation'], queryFn: () => api<{ data: Eligibility & { student: { matric_no: string; programme: string; level: number; status: string } } }>('/my/graduation').then(r => r.data) })
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  const d = q.data
  const c = d.candidate
  return (
    <>
      <PageHeader title="My graduation" description={`${d.student.matric_no} · ${d.student.programme}`} />
      <div className="grid gap-6 lg:grid-cols-2">
        <Card title={d.eligible ? 'You meet the graduation requirements' : 'Graduation requirements'}>
          {d.degree_class && <p className="mb-2 text-sm">On your current CGPA of {d.cgpa?.toFixed(2)}, your class of degree would be <b>{d.degree_class}</b>.</p>}
          <Checks checks={d.checks} />
        </Card>
        <Card title="Clearance and award">
          {!c ? <p className="text-sm text-muted">{d.eligible ? 'The Registry will nominate you for graduation and clearance will open here.' : 'Clearance opens once you meet the requirements and are nominated.'}</p> : (
            <>
              <p className="mb-2 text-sm">Status: <StatusBadge status={c.status} /></p>
              <ul className="divide-y divide-line text-sm">{c.clearances?.map(x => <li key={x.id} className="flex justify-between py-2"><span>{x.unit}{x.remarks && x.status === 'refused' && <span className="block text-xs text-bad">{x.remarks}</span>}</span><StatusBadge status={x.status} /></li>)}</ul>
              {c.award && <p className="mt-3 text-sm">Award number <b>{c.award.award_no}</b>{c.award.certificate_no && <>, certificate {c.award.certificate_no}</>}.</p>}
            </>
          )}
        </Card>
      </div>
    </>
  )
}
