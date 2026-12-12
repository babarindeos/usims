import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Button, Card, ErrorNotice, PageHeader, SelectField, Spinner, StatusBadge, TextField } from '../../design-system'
import { api } from '../../lib/api'
import { useMutate } from '../../lib/useMutate'

type Stage = {
  id?: number; code: string; name: string; permission_code: string; due_in_hours: number | null; can_return: boolean
  escalate_after_hours: number | null; escalation_permission_code: string | null
}
type Definition = {
  id: number; process: string; code: string; name: string; version: number; conditions: Record<string, string> | null
  priority: number; allow_self_approval: boolean; status: string; stages: Stage[]
}
type Perm = { code: string; module: string; description: string; roles: string[] }
type Payload = { data: Definition[]; meta: { permissions: Perm[] } }

const label = (process: string) => process.replace(/_/g, ' ').replace(/^./, c => c.toUpperCase())
const hours = (h: number | null) => (h ? (h % 24 === 0 ? `${h / 24} day${h === 24 ? '' : 's'}` : `${h} hours`) : null)

function Who({ code, perms }: { code: string | null; perms: Perm[] }) {
  if (!code) return null
  const p = perms.find(x => x.code === code)
  return <span title={code}>{p?.roles.length ? p.roles.join(', ') : 'No role holds this yet'}<span className="ml-1 font-mono text-xs text-muted">({code})</span></span>
}

function StagesTable({ d, perms }: { d: Definition; perms: Perm[] }) {
  if (!d.stages.length) return <p className="text-sm text-muted">No stages: submissions are approved at once.</p>
  return (
    <table className="w-full text-sm">
      <thead className="text-left text-xs text-muted"><tr><th className="py-1 pr-3">Stage</th><th className="pr-3">Who decides</th><th className="pr-3">Due</th><th>If overdue</th></tr></thead>
      <tbody>
        {d.stages.map((s, i) => (
          <tr key={s.id ?? i} className="border-t border-line align-top">
            <td className="py-2 pr-3">{i + 1}. {s.name}{!s.can_return && <span className="block text-xs text-muted">Cannot return for correction</span>}</td>
            <td className="py-2 pr-3"><Who code={s.permission_code} perms={perms} /></td>
            <td className="py-2 pr-3">{hours(s.due_in_hours) ?? <span className="text-muted">No due time</span>}</td>
            <td className="py-2">{s.escalation_permission_code
              ? <>After a further {hours(s.escalate_after_hours)}, also <Who code={s.escalation_permission_code} perms={perms} /></>
              : <span className="text-muted">{s.due_in_hours ? 'Reminders only' : '—'}</span>}</td>
          </tr>
        ))}
      </tbody>
    </table>
  )
}

function PermSelect({ label: l, value, perms, onChange, optional }: { label: string; value: string; perms: Perm[]; onChange: (v: string) => void; optional?: boolean }) {
  const modules = [...new Set(perms.map(p => p.module))]
  return (
    <SelectField label={l} value={value} onChange={e => onChange(e.target.value)} required={!optional}>
      <option value="">{optional ? 'No escalation' : 'Choose…'}</option>
      {modules.map(m => <optgroup key={m} label={m}>{perms.filter(p => p.module === m).map(p => <option key={p.code} value={p.code}>{p.description} ({p.code})</option>)}</optgroup>)}
    </SelectField>
  )
}

const num = (v: string) => (v === '' ? null : Number(v))

/** Changing a chain creates a new version that replaces the old one; approvals already running keep their stages. */
function Editor({ d, perms, onDone }: { d: Definition; perms: Perm[]; onDone: () => void }) {
  const [name, setName] = useState(d.name)
  const [code, setCode] = useState(`${d.code.replace(/\.v\d+$/, '')}.v${d.version + 1}`)
  const [self, setSelf] = useState(d.allow_self_approval)
  const [stages, setStages] = useState<Stage[]>(d.stages.map(s => ({ code: s.code, name: s.name, permission_code: s.permission_code, due_in_hours: s.due_in_hours, can_return: s.can_return, escalate_after_hours: s.escalate_after_hours, escalation_permission_code: s.escalation_permission_code })))
  const save = useMutate('POST', '/workflow-definitions', [['workflow-definitions']])
  const set = (i: number, patch: Partial<Stage>) => setStages(stages.map((s, j) => (j === i ? { ...s, ...patch } : s)))
  const move = (i: number, by: number) => { const next = [...stages]; [next[i], next[i + by]] = [next[i + by], next[i]]; setStages(next) }
  const submit = () => save.mutate({
    process: d.process, code, name, conditions: d.conditions, priority: d.priority, allow_self_approval: self, replaces: d.id,
    stages: stages.map(s => ({ ...s, escalation_permission_code: s.escalation_permission_code || null, escalate_after_hours: s.escalation_permission_code ? s.escalate_after_hours : null })),
  }, { onSuccess: onDone })
  return (
    <form className="space-y-4" onSubmit={e => { e.preventDefault(); submit() }}>
      <div className="grid gap-3 sm:grid-cols-2">
        <TextField label="Name" value={name} onChange={e => setName(e.target.value)} required />
        <TextField label="Code of the new version" value={code} onChange={e => setCode(e.target.value)} required hint="Must differ from every earlier version." />
      </div>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={self} onChange={e => setSelf(e.target.checked)} /> Allow people to decide on submissions they made themselves</label>
      {stages.map((s, i) => (
        <fieldset key={i} className="rounded-md border border-line p-3">
          <legend className="px-1 text-sm font-medium">Stage {i + 1}</legend>
          <div className="grid gap-3 sm:grid-cols-3">
            <TextField label="Stage name" value={s.name} onChange={e => set(i, { name: e.target.value })} required />
            <TextField label="Stage code" value={s.code} onChange={e => set(i, { code: e.target.value })} required />
            <PermSelect label="Who decides" value={s.permission_code} perms={perms} onChange={v => set(i, { permission_code: v })} />
            <TextField label="Due within (hours)" type="number" min={1} value={s.due_in_hours ?? ''} onChange={e => set(i, { due_in_hours: num(e.target.value) })} hint="Leave empty for no reminders." />
            <PermSelect label="Escalate to" optional value={s.escalation_permission_code ?? ''} perms={perms} onChange={v => set(i, { escalation_permission_code: v || null })} />
            <TextField label="Escalate after overdue by (hours)" type="number" min={1} value={s.escalate_after_hours ?? ''} disabled={!s.escalation_permission_code} required={!!s.escalation_permission_code} onChange={e => set(i, { escalate_after_hours: num(e.target.value) })} />
          </div>
          <div className="mt-3 flex flex-wrap items-center gap-4 text-sm">
            <label className="flex items-center gap-2"><input type="checkbox" checked={s.can_return} onChange={e => set(i, { can_return: e.target.checked })} /> Can return for correction</label>
            {i > 0 && <button type="button" className="text-brand" onClick={() => move(i, -1)}>Move up</button>}
            {i < stages.length - 1 && <button type="button" className="text-brand" onClick={() => move(i, 1)}>Move down</button>}
            <button type="button" className="text-bad" onClick={() => setStages(stages.filter((_, j) => j !== i))}>Remove stage</button>
          </div>
        </fieldset>
      ))}
      <Button type="button" variant="ghost" onClick={() => setStages([...stages, { code: `stage${stages.length + 1}`, name: '', permission_code: '', due_in_hours: null, can_return: true, escalate_after_hours: null, escalation_permission_code: null }])}>Add stage</Button>
      {save.error && <ErrorNotice error={save.error} />}
      <div className="flex gap-2"><Button type="submit" busy={save.isPending}>Save as version {d.version + 1}</Button><Button type="button" variant="ghost" onClick={onDone}>Cancel</Button></div>
    </form>
  )
}

export function ApprovalChainsPage() {
  const q = useQuery({ queryKey: ['workflow-definitions'], queryFn: () => api<Payload>('/workflow-definitions') })
  const [editing, setEditing] = useState<number | null>(null)
  const [retiring, setRetiring] = useState<number | null>(null)
  const [showRetired, setShowRetired] = useState(false)
  const retire = useMutate<{ id: number }>('POST', b => `/workflow-definitions/${b.id}/retire`, [['workflow-definitions']])
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  const perms = q.data.meta.permissions
  const rows = q.data.data.filter(d => showRetired || d.status === 'active')
  const processes = [...new Set(rows.map(d => d.process))]
  return (
    <>
      <PageHeader title="Approval chains" description="Who decides at each stage of every approval, how long each stage has, and who it escalates to when overdue. Changes create a new version; approvals already under way keep their stages." />
      <label className="mb-4 flex items-center gap-2 text-sm"><input type="checkbox" checked={showRetired} onChange={e => setShowRetired(e.target.checked)} /> Show earlier versions</label>
      <div className="space-y-4">
        {processes.map(p => rows.filter(d => d.process === p).map(d => (
          <Card key={d.id} title={`${d.name} · version ${d.version}`} actions={
            <div className="flex items-center gap-3 text-sm">
              <StatusBadge status={d.status} />
              {d.status === 'active' && editing !== d.id && <button className="text-brand" onClick={() => setEditing(d.id)}>Change</button>}
              {d.status === 'active' && editing !== d.id && (retiring === d.id
                ? <><button className="text-bad" onClick={() => retire.mutate({ id: d.id }, { onSuccess: () => setRetiring(null) })}>Confirm retirement</button><button className="text-muted" onClick={() => setRetiring(null)}>Keep</button></>
                : <button className="text-muted" onClick={() => setRetiring(d.id)}>Retire</button>)}
            </div>}>
            <p className="mb-3 text-xs text-muted">
              {label(d.process)} · <span className="font-mono">{d.code}</span>
              {d.conditions && Object.keys(d.conditions).length > 0 && <> · applies when {Object.entries(d.conditions).map(([k, v]) => `${k.replace(/_/g, ' ')} is ${v}`).join(' and ')}</>}
              {d.allow_self_approval && ' · self-approval allowed'}
            </p>
            {retiring === d.id && <p className="mb-3 text-sm text-warn">With no active version, new submissions for this process are refused until one is created.</p>}
            {editing === d.id ? <Editor d={d} perms={perms} onDone={() => setEditing(null)} /> : <StagesTable d={d} perms={perms} />}
          </Card>
        )))}
      </div>
      {retire.error && <ErrorNotice error={retire.error} />}
    </>
  )
}
