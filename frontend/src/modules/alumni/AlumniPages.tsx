import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, Spinner, TextAreaField, TextField } from '../../design-system'
import { api, qs } from '../../lib/api'
import type { Paginated } from '../../lib/types'
import { useMutate } from '../../lib/useMutate'
import { label, useSessions } from '../academic/shared'
import { Field } from '../finance/ui'

type Alumnus = {
  id: string; alumni_no: string; name: string; programme: string; faculty: string | null; session: string; award: string; degree_class: string | null
  employer: string | null; occupation: string | null; association_member: boolean; email: string | null; consents_to_contact: boolean
  phone?: string | null; address?: string | null; country?: string | null; association_chapter?: string | null; association_joined_on?: string | null
  student?: { id: string; matric_no: string }
  engagements?: { id: number; kind: string; title: string; occurred_on: string; notes: string | null; by: string | null }[]
}

const KINDS = ['event', 'mentoring', 'donation_pledge', 'survey', 'career_update', 'other']

export function AlumniPage() {
  const sessions = useSessions()
  const [f, setF] = useState({ q: '', session: '', members: '' })
  const [page, setPage] = useState(1)
  const rows = useQuery({ queryKey: ['alumni', f, page], queryFn: () => api<Paginated<Alumnus>>(`/alumni${qs({ ...f, page })}`) })
  const set = (k: string, v: string) => { setF({ ...f, [k]: v }); setPage(1) }
  return (
    <>
      <PageHeader title="Alumni" description="Graduates keep their student record and gain an alumni record when their degree is awarded. Email is shown only where the graduate agreed to be contacted." />
      <Card>
        <div className="mb-3 grid gap-3 sm:grid-cols-3">
          <TextField label="Search" placeholder="Name, alumni no or employer" value={f.q} onChange={e => set('q', e.target.value)} />
          <SelectField label="Graduated in" value={f.session} onChange={e => set('session', e.target.value)}><option value="">Any session</option>{sessions.data?.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</SelectField>
          <SelectField label="Association" value={f.members} onChange={e => set('members', e.target.value)}><option value="">Everyone</option><option value="1">Members only</option></SelectField>
        </div>
        <DataTable rows={rows.data?.data} loading={rows.isLoading} rowKey={r => r.id} empty="No alumni yet. Records appear when senate approves a graduating list." columns={[
          { key: 'n', header: 'Graduate', render: r => <Link className="text-brand" to={`/alumni/${r.id}`}>{r.name}<span className="block font-mono text-xs text-muted">{r.alumni_no}</span></Link> },
          { key: 'p', header: 'Programme', render: r => <>{r.programme}<span className="block text-xs text-muted">{r.session}, {r.degree_class ?? 'unclassified'}</span></> },
          { key: 'w', header: 'Work', render: r => [r.occupation, r.employer].filter(Boolean).join(' at ') || <span className="text-muted">Not shared</span> },
          { key: 'm', header: 'Association', render: r => r.association_member ? 'Member' : '' },
          { key: 'e', header: 'Email', render: r => r.email ?? '' },
        ]} />
        {rows.data?.meta && rows.data.meta.last_page > 1 && <div className="mt-3 flex gap-2 text-sm"><Button variant="ghost" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button><span>Page {page} of {rows.data.meta.last_page}</span><Button variant="ghost" disabled={page >= rows.data.meta.last_page} onClick={() => setPage(page + 1)}>Next</Button></div>}
      </Card>
    </>
  )
}

function Profile({ a }: { a: Alumnus }) {
  return (
    <Card title="Alumni record">
      <dl className="grid gap-3 sm:grid-cols-2">
        <Field label="Alumni no">{a.alumni_no}</Field>
        <Field label="Award">{a.award}, {a.degree_class ?? 'unclassified'}</Field>
        <Field label="Programme">{a.programme}</Field>
        <Field label="Graduated">{a.session}</Field>
        <Field label="Email">{a.email ?? '–'}</Field>
        <Field label="Phone">{a.phone ?? '–'}</Field>
        <Field label="Work">{[a.occupation, a.employer].filter(Boolean).join(' at ') || '–'}</Field>
        <Field label="Country">{a.country ?? '–'}</Field>
        <Field label="Association">{a.association_member ? `Member${a.association_chapter ? `, ${a.association_chapter} chapter` : ''}${a.association_joined_on ? ` since ${formatDate(a.association_joined_on)}` : ''}` : 'Not a member'}</Field>
        <Field label="Contact">{a.consents_to_contact ? 'Agrees to be contacted' : 'Does not want to be contacted'}</Field>
      </dl>
    </Card>
  )
}

function Engagements({ a }: { a: Alumnus }) {
  return (
    <Card title="Engagement">
      <ul className="space-y-2 text-sm">
        {a.engagements?.map(e => <li key={e.id}><b>{e.title}</b> <span className="text-muted">· {label(e.kind)} · {formatDate(e.occurred_on)}{e.by && ` · ${e.by}`}</span>{e.notes && <span className="block text-muted">{e.notes}</span>}</li>)}
        {!a.engagements?.length && <li className="text-muted">Nothing recorded yet.</li>}
      </ul>
    </Card>
  )
}

export function AlumnusPage() {
  const { id } = useParams()
  const { can } = useAuth()
  const key = ['alumnus', id!]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: Alumnus }>(`/alumni/${id}`).then(r => r.data) })
  const [e, setE] = useState({ kind: 'event', title: '', occurred_on: '', notes: '' })
  const engage = useMutate<typeof e>('POST', `/alumni/${id}/engagements`, [key])
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  return (
    <>
      <PageHeader title={q.data.name} description={q.data.alumni_no} actions={q.data.student && <Link className="text-sm text-brand" to={`/students/${q.data.student.id}/academic-record`}>Academic record</Link>} />
      <div className="grid gap-6 lg:grid-cols-2">
        <Profile a={q.data} />
        <div className="space-y-6">
          <Engagements a={q.data} />
          {can('alumni.manage') && (
            <Card title="Record engagement">
              <form className="grid gap-2 sm:grid-cols-2" onSubmit={ev => { ev.preventDefault(); engage.mutate(e, { onSuccess: () => setE({ ...e, title: '', notes: '' }) }) }}>
                <SelectField label="Kind" value={e.kind} onChange={ev => setE({ ...e, kind: ev.target.value })}>{KINDS.map(k => <option key={k} value={k}>{label(k)}</option>)}</SelectField>
                <TextField label="Date" type="date" value={e.occurred_on} onChange={ev => setE({ ...e, occurred_on: ev.target.value })} required />
                <TextField className="sm:col-span-2" label="Title" value={e.title} onChange={ev => setE({ ...e, title: ev.target.value })} required />
                <TextAreaField className="sm:col-span-2" label="Notes" value={e.notes} onChange={ev => setE({ ...e, notes: ev.target.value })} />
                {engage.error && <div className="sm:col-span-2"><ErrorNotice error={engage.error} /></div>}
                <div><Button type="submit" busy={engage.isPending}>Record</Button></div>
              </form>
            </Card>
          )}
        </div>
      </div>
    </>
  )
}

/** The graduate's own alumni profile. */
export function MyAlumniPage() {
  const q = useQuery({ queryKey: ['my-alumni'], queryFn: () => api<{ data: Alumnus }>('/my/alumni').then(r => r.data) })
  const [f, setF] = useState<Record<string, string | boolean> | null>(null)
  const save = useMutate<object>('PATCH', '/my/alumni', [['my-alumni']])
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  const a = q.data
  const form = f ?? { email: a.email ?? '', phone: a.phone ?? '', address: a.address ?? '', country: a.country ?? '', employer: a.employer ?? '', occupation: a.occupation ?? '', association_member: a.association_member, association_chapter: a.association_chapter ?? '', consents_to_contact: a.consents_to_contact }
  const set = (k: string, v: string | boolean) => setF({ ...form, [k]: v })
  return (
    <>
      <PageHeader title="My alumni record" description="Keep your details current so the university and your alumni association can reach you." />
      <div className="grid gap-6 lg:grid-cols-2">
        <Profile a={a} />
        <Card title="Update your details">
          <form className="grid gap-3 sm:grid-cols-2" onSubmit={e => { e.preventDefault(); save.mutate(Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v === '' ? null : v])), { onSuccess: () => setF(null) }) }}>
            <TextField label="Email" type="email" value={String(form.email)} onChange={e => set('email', e.target.value)} />
            <TextField label="Phone" value={String(form.phone)} onChange={e => set('phone', e.target.value)} />
            <TextField label="Occupation" value={String(form.occupation)} onChange={e => set('occupation', e.target.value)} />
            <TextField label="Employer" value={String(form.employer)} onChange={e => set('employer', e.target.value)} />
            <TextField label="Country" value={String(form.country)} onChange={e => set('country', e.target.value)} />
            <TextField label="Association chapter" value={String(form.association_chapter)} onChange={e => set('association_chapter', e.target.value)} />
            <TextAreaField className="sm:col-span-2" label="Address" value={String(form.address)} onChange={e => set('address', e.target.value)} />
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={!!form.association_member} onChange={e => set('association_member', e.target.checked)} /> I am a member of the alumni association</label>
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={!!form.consents_to_contact} onChange={e => set('consents_to_contact', e.target.checked)} /> The university may contact me</label>
            {save.error && <div className="sm:col-span-2"><ErrorNotice error={save.error} /></div>}
            <div><Button type="submit" busy={save.isPending}>Save</Button></div>
          </form>
        </Card>
        <Engagements a={a} />
      </div>
    </>
  )
}
