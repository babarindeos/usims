import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, Spinner, Stat, StatusBadge, TextField } from '../../design-system'
import { api, qs } from '../../lib/api'
import { useMutate } from '../../lib/useMutate'

type Settings = {
  lms_provision_statuses: string[]; lms_drop_action: 'suspend' | 'unenrol'; lms_role_map: Record<string, string | null>
  lms_role_ids: Record<string, number>; lms_course_category_id: number; lms_auth: string; lms_max_attempts: number
}
type Status = {
  connection: { configured: boolean; checked: boolean; ok: boolean | null; site: { name: string; release: string; url: string; functions: number } | null; error: string | null }
  mapped: { students: number; staff: number; courses: number }
  events: { pending: number; succeeded: number; failed: number }
  last_success_at: string | null
  settings: Settings
}
type SyncEvent = { uuid: string; type: string; summary: string; status: string; attempts: number; last_error: string | null; created_at: string; next_attempt_at: string | null; succeeded_at: string | null }

const TYPES: Record<string, string> = { 'user.provision': 'Create or update user', 'user.suspend': 'Suspend or restore user', 'course.upsert': 'Create or update course', enrol: 'Enrolment' }

/** Integrations > Moodle (PRD 12.13). Everything shown comes from real calls and the sync queue. */
export function MoodlePage() {
  const { can } = useAuth()
  const [check, setCheck] = useState(false)
  const status = useQuery({ queryKey: ['moodle', check], queryFn: () => api<{ data: Status }>(`/integrations/moodle${check ? '?check=1' : ''}`).then(r => r.data) })
  const [filter, setFilter] = useState({ status: '', type: '' })
  const [page, setPage] = useState(1)
  const events = useQuery({ queryKey: ['moodle-events', filter, page], queryFn: () => api<{ data: SyncEvent[]; meta: { current_page: number; last_page: number; total: number } }>(`/integrations/moodle/events${qs({ ...filter, page })}`) })
  const retryAll = useMutate('POST', '/integrations/moodle/events/retry', [['moodle'], ['moodle-events']])
  const retryOne = useMutate<string>('POST', id => `/integrations/moodle/events/${id}/retry`, [['moodle'], ['moodle-events']])
  const reconcile = useMutate<Record<string, never>, { data: Record<string, number> }>('POST', '/integrations/moodle/reconcile', [['moodle'], ['moodle-events']])
  const s = status.data
  if (!s) return status.error ? <ErrorNotice error={status.error} /> : <Spinner />
  const manage = can('integrations.manage')

  return (
    <>
      <PageHeader title="Moodle integration" description="USIMS creates Moodle users, courses and enrolments through Moodle's web services. Changes queue here and are retried automatically if Moodle is unavailable." />
      <Card title="Connection" className="mb-6">
        {!s.connection.configured ? (
          <p className="text-sm">Moodle is <span className="font-medium text-bad">not configured</span>. Set <code>MOODLE_URL</code> and <code>MOODLE_TOKEN</code> on the server (see the Moodle setup guide). Until then, changes wait in the queue and nothing is sent.</p>
        ) : !s.connection.checked ? (
          <div className="flex items-center gap-3 text-sm"><span>Moodle is configured.</span><Button variant="secondary" onClick={() => setCheck(true)}>Check connection</Button></div>
        ) : s.connection.ok ? (
          <p className="text-sm"><span className="font-medium text-ok">Connected</span> to {s.connection.site?.name} (Moodle {s.connection.site?.release}), {s.connection.site?.functions} web service functions allowed for the token.</p>
        ) : (
          <p className="text-sm"><span className="font-medium text-bad">Connection failed:</span> {s.connection.error}</p>
        )}
      </Card>
      <div className="mb-6 grid gap-4 sm:grid-cols-3 lg:grid-cols-6">
        <Stat label="Students in Moodle" value={s.mapped.students} />
        <Stat label="Staff in Moodle" value={s.mapped.staff} />
        <Stat label="Courses in Moodle" value={s.mapped.courses} />
        <Stat label="Waiting" value={s.events.pending} />
        <Stat label="Succeeded" value={s.events.succeeded} hint={s.last_success_at ? `Last ${formatDate(s.last_success_at, true)}` : undefined} />
        <Stat label="Failed" value={s.events.failed} />
      </div>
      <Card title="Sync queue" className="mb-6" actions={manage && (
        <div className="flex gap-2">
          <Button variant="secondary" busy={reconcile.isPending} onClick={() => reconcile.mutate({})}>Find missing items</Button>
          <Button busy={retryAll.isPending} disabled={!s.events.failed} onClick={() => retryAll.mutate(undefined)}>Retry all failed</Button>
        </div>
      )}>
        {reconcile.data && <p className="mb-3 text-sm">Queued {Object.entries(reconcile.data.data).map(([k, v]) => `${v} ${k.replace(/_/g, ' ')}`).join(', ')}.</p>}
        <ErrorNotice error={retryAll.error ?? retryOne.error ?? reconcile.error} />
        <div className="mb-3 grid gap-3 sm:grid-cols-3">
          <SelectField label="Status" value={filter.status} onChange={e => { setFilter({ ...filter, status: e.target.value }); setPage(1) }}>
            <option value="">Any</option>{['pending', 'processing', 'succeeded', 'failed'].map(x => <option key={x} value={x}>{x}</option>)}
          </SelectField>
          <SelectField label="Type" value={filter.type} onChange={e => { setFilter({ ...filter, type: e.target.value }); setPage(1) }}>
            <option value="">Any</option>{Object.entries(TYPES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </SelectField>
        </div>
        <DataTable rows={events.data?.data} loading={events.isLoading} rowKey={e => e.uuid} empty="Nothing has been queued yet." columns={[
          { key: 'w', header: 'When', render: e => formatDate(e.created_at, true) },
          { key: 't', header: 'Change', render: e => <>{TYPES[e.type] ?? e.type}<span className="block text-xs text-muted">{e.summary}</span></> },
          { key: 'a', header: 'Attempts', render: e => e.attempts },
          { key: 's', header: 'Status', render: e => <><StatusBadge status={e.status} />{e.last_error && e.status !== 'succeeded' && <span className="block max-w-xs text-xs text-bad">{e.last_error}</span>}{e.status === 'pending' && e.next_attempt_at && e.attempts > 0 && <span className="block text-xs text-muted">Next try {formatDate(e.next_attempt_at, true)}</span>}</> },
          { key: 'r', header: '', render: e => manage && e.status === 'failed' && <Button variant="ghost" busy={retryOne.isPending && retryOne.variables === e.uuid} onClick={() => retryOne.mutate(e.uuid)}>Retry</Button> },
        ]} />
        {events.data?.meta && events.data.meta.last_page > 1 && (
          <div className="mt-3 flex items-center gap-2 text-sm">
            <Button variant="ghost" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
            <span>Page {page} of {events.data.meta.last_page} ({events.data.meta.total})</span>
            <Button variant="ghost" disabled={page >= events.data.meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
          </div>
        )}
      </Card>
      <SettingsCard settings={s.settings} manage={manage} />
    </>
  )
}

function SettingsCard({ settings, manage }: { settings: Settings; manage: boolean }) {
  const [form, setForm] = useState(settings)
  const save = useMutate<Partial<Settings>>('PATCH', '/integrations/moodle/settings', [['moodle']])
  const roles = Object.keys(form.lms_role_ids)
  return (
    <Card title="Sync policy">
      <div className="grid gap-3 sm:grid-cols-3">
        <SelectField label="Create Moodle accounts when a student is" disabled={!manage} value={form.lms_provision_statuses.join(',')} onChange={e => setForm({ ...form, lms_provision_statuses: e.target.value.split(',') })}>
          <option value="active">Active (after first approved registration)</option>
          <option value="matriculated,active">Matriculated</option>
        </SelectField>
        <SelectField label="When a course is dropped" disabled={!manage} value={form.lms_drop_action} onChange={e => setForm({ ...form, lms_drop_action: e.target.value as Settings['lms_drop_action'] })}>
          <option value="suspend">Suspend the enrolment (keeps work)</option>
          <option value="unenrol">Remove the enrolment</option>
        </SelectField>
        <SelectField label="Moodle sign-in method for new users" disabled={!manage} value={form.lms_auth} onChange={e => setForm({ ...form, lms_auth: e.target.value })}>
          {['oauth2', 'oidc', 'saml2', 'cas', 'ldap', 'manual'].map(a => <option key={a} value={a}>{a}</option>)}
        </SelectField>
        <TextField label="Course category id" type="number" min={1} disabled={!manage} value={form.lms_course_category_id} onChange={e => setForm({ ...form, lms_course_category_id: Number(e.target.value) })} />
        <TextField label="Attempts before a change is marked failed" type="number" min={1} max={20} disabled={!manage} value={form.lms_max_attempts} onChange={e => setForm({ ...form, lms_max_attempts: Number(e.target.value) })} />
      </div>
      <h3 className="mb-2 mt-4 text-sm font-medium">Moodle role ids</h3>
      <div className="grid gap-3 sm:grid-cols-3">
        {roles.map(r => <TextField key={r} label={r} type="number" min={1} disabled={!manage} value={form.lms_role_ids[r]} onChange={e => setForm({ ...form, lms_role_ids: { ...form.lms_role_ids, [r]: Number(e.target.value) } })} />)}
      </div>
      <h3 className="mb-2 mt-4 text-sm font-medium">Teaching role in USIMS to Moodle role</h3>
      <div className="grid gap-3 sm:grid-cols-3">
        {Object.entries(form.lms_role_map).map(([k, v]) => (
          <SelectField key={k} label={k.replace(/_/g, ' ')} disabled={!manage} value={v ?? ''} onChange={e => setForm({ ...form, lms_role_map: { ...form.lms_role_map, [k]: e.target.value || null } })}>
            <option value="">Not enrolled</option>{roles.map(r => <option key={r} value={r}>{r}</option>)}
          </SelectField>
        ))}
      </div>
      {manage && <><ErrorNotice error={save.error} /><Button className="mt-4" busy={save.isPending} onClick={() => save.mutate(form)}>Save policy</Button>{save.isSuccess && <span className="ml-3 text-sm text-ok">Saved.</span>}</>}
    </Card>
  )
}
