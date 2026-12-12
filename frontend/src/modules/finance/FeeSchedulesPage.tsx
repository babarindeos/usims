import { useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, StatusBadge, TextField } from '../../design-system'
import { api, ApiError } from '../../lib/api'
import { useMutate } from '../../lib/useMutate'
import { useSessions } from '../academic/shared'
import type { FeeSchedule } from './types'

/** Fee schedules by session. Bursary drafts them; the Bursar approves through the approval chain. */
export function FeeSchedulesPage() {
  const { can } = useAuth()
  const navigate = useNavigate()
  const sessions = useSessions()
  const [session, setSession] = useState('')
  const [status, setStatus] = useState('')
  const rows = useQuery({ queryKey: ['fee-schedules', session, status], queryFn: () => api<{ data: FeeSchedule[] }>(`/fee-schedules?session=${session}&status=${status}`).then(r => r.data) })
  const create = useMutate<Record<string, unknown>, { data: FeeSchedule }>('POST', '/fee-schedules', [['fee-schedules']])
  const [form, setForm] = useState({ academic_session_id: '', name: '', due_on: '' })
  const err = create.error instanceof ApiError ? create.error : null

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    const res = await create.mutateAsync({ ...form, academic_session_id: Number(form.academic_session_id), due_on: form.due_on || null })
    navigate(`/finance/schedules/${res.data.id}`)
  }

  return (
    <>
      <PageHeader title="Fee schedules" description="What each group of students pays in a session. A schedule is charged only after the Bursar approves it; changes after approval are made in a new version." />
      {can('fees.configure') && (
        <Card title="New schedule" className="mb-6">
          <form onSubmit={submit} className="grid gap-3 sm:grid-cols-4">
            <SelectField label="Session" required value={form.academic_session_id} onChange={e => setForm({ ...form, academic_session_id: e.target.value })} error={err?.fieldError('academic_session_id')}>
              <option value="">Choose…</option>
              {sessions.data?.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
            </SelectField>
            <TextField label="Name" required placeholder="Undergraduate school fees" value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} error={err?.fieldError('name')} />
            <TextField label="Due date" type="date" value={form.due_on} onChange={e => setForm({ ...form, due_on: e.target.value })} />
            <div className="flex items-end"><Button type="submit" busy={create.isPending}>Create draft</Button></div>
          </form>
          {err && !err.fieldError('name') && !err.fieldError('academic_session_id') && <div className="mt-2"><ErrorNotice error={err} /></div>}
        </Card>
      )}
      <Card>
        <div className="mb-3 flex flex-wrap gap-3">
          <SelectField label="Session" value={session} onChange={e => setSession(e.target.value)} className="max-w-xs">
            <option value="">All sessions</option>
            {sessions.data?.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
          </SelectField>
          <SelectField label="Status" value={status} onChange={e => setStatus(e.target.value)} className="max-w-xs">
            <option value="">Any</option>
            {['draft', 'in_review', 'returned', 'approved', 'rejected', 'retired'].map(s => <option key={s} value={s}>{s.replace('_', ' ')}</option>)}
          </SelectField>
        </div>
        <DataTable rows={rows.data} loading={rows.isLoading} rowKey={r => r.id} empty="No fee schedules yet." columns={[
          { key: 'n', header: 'Schedule', render: r => <Link className="font-medium text-brand" to={`/finance/schedules/${r.id}`}>{r.name}</Link> },
          { key: 's', header: 'Session', render: r => r.session?.name },
          { key: 'v', header: 'Version', render: r => `v${r.version}` },
          { key: 'l', header: 'Fees', render: r => r.lines_count },
          { key: 'd', header: 'Due', render: r => formatDate(r.due_on) },
          { key: 'st', header: 'Status', render: r => <StatusBadge status={r.status} /> },
        ]} />
      </Card>
    </>
  )
}

