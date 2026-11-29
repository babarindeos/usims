import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Button, Card, ErrorNotice, PageHeader, Spinner, StatusBadge, TextAreaField, TextField, formatDate } from '../../design-system'
import { api } from '../../lib/api'
import { useMutate } from '../../lib/useMutate'

type Template = { id: number; code: string; channel: string; subject: string | null; body: string; mandatory: boolean; active: boolean; variables: string[]; updated_at: string | null; updated_by: string | null }
const CHANNELS: Record<string, string> = { in_app: 'In the app', mail: 'Email', sms: 'SMS' }

function Editor({ t, onDone }: { t: Template; onDone: () => void }) {
  const [f, setF] = useState({ subject: t.subject ?? '', body: t.body, active: t.active })
  const save = useMutate<typeof f>('PATCH', `/notification-templates/${t.id}`, [['notification-templates']])
  return (
    <form className="mt-3 space-y-3" onSubmit={e => { e.preventDefault(); save.mutate(f, { onSuccess: onDone }) }}>
      <TextField label="Subject or title" value={f.subject} onChange={e => setF({ ...f, subject: e.target.value })} />
      <TextAreaField label="Message" rows={6} value={f.body} onChange={e => setF({ ...f, body: e.target.value })} required />
      <p className="text-xs text-muted">Placeholders you can use: {t.variables.length ? t.variables.map(v => <code key={v} className="mr-1 rounded bg-canvas px-1">{`{{ ${v} }}`}</code>) : 'none'}</p>
      {!t.mandatory && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.active} onChange={e => setF({ ...f, active: e.target.checked })} /> Send this message</label>}
      {save.error && <ErrorNotice error={save.error} />}
      <div className="flex gap-2"><Button type="submit" busy={save.isPending}>Save</Button><Button type="button" variant="ghost" onClick={onDone}>Cancel</Button></div>
    </form>
  )
}

/** The wording of every message USIMS sends. Which events send messages is fixed by the system. */
export function NotificationTemplatesPage() {
  const q = useQuery({ queryKey: ['notification-templates'], queryFn: () => api<{ data: Template[] }>('/notification-templates').then(r => r.data) })
  const [editing, setEditing] = useState<number | null>(null)
  const [filter, setFilter] = useState('')
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  const rows = q.data.filter(t => !filter || `${t.code} ${t.subject} ${t.body}`.toLowerCase().includes(filter.toLowerCase()))
  return (
    <>
      <PageHeader title="Message templates" description="The wording of emails and in-app notices. Changes apply to messages sent from now on and are recorded in the audit trail." />
      <div className="mb-4 max-w-sm"><TextField label="Find" value={filter} onChange={e => setFilter(e.target.value)} placeholder="e.g. password, offer, result" /></div>
      <div className="space-y-3">
        {rows.map(t => (
          <Card key={t.id}>
            <div className="flex flex-wrap items-start justify-between gap-2">
              <div>
                <p className="font-mono text-xs text-muted">{t.code} · {CHANNELS[t.channel] ?? t.channel}{t.mandatory && ' · always sent'}</p>
                <p className="text-sm font-medium">{t.subject}</p>
              </div>
              <div className="flex items-center gap-3">{!t.active && <StatusBadge status="inactive" />}{editing !== t.id && <button className="text-sm text-brand" onClick={() => setEditing(t.id)}>Edit</button>}</div>
            </div>
            {editing === t.id ? <Editor t={t} onDone={() => setEditing(null)} /> : <p className="mt-1 whitespace-pre-line text-sm text-muted">{t.body}</p>}
            {t.updated_by && <p className="mt-2 text-xs text-muted">Last changed by {t.updated_by}, {formatDate(t.updated_at, true)}</p>}
          </Card>
        ))}
      </div>
    </>
  )
}
