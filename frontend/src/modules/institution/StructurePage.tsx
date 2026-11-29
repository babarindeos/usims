import { useState, type FormEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, ErrorNotice, PageHeader, SelectField, Spinner, StatusBadge, TextField } from '../../design-system'
import { api, ApiError } from '../../lib/api'
import type { OrgUnit } from '../../lib/types'
import { useMutate } from '../../lib/useMutate'

type UnitType = { code: string; name: string; is_academic: boolean }

export function StructurePage() {
  const { can } = useAuth()
  const units = useQuery({ queryKey: ['org-units'], queryFn: () => api<{ data: OrgUnit[] }>('/org-units').then(r => r.data) })
  const types = useQuery({ queryKey: ['org-unit-types'], queryFn: () => api<{ data: UnitType[] }>('/org-unit-types').then(r => r.data) })
  const [editing, setEditing] = useState<OrgUnit | null>(null)
  const create = useMutate<Record<string, string | null>>(editing ? 'PATCH' : 'POST', editing ? `/org-units/${editing.id}` : '/org-units', [['org-units']])
  const blank = { parent_id: '', type: 'department', code: '', name: '', status: 'active' }
  const [form, setForm] = useState(blank)
  const edit = (u: OrgUnit) => { create.reset(); setEditing(u); setForm({ parent_id: u.parent_id ?? '', type: u.type?.code ?? 'department', code: u.code, name: u.name, status: u.status }) }
  const stop = () => { create.reset(); setEditing(null); setForm(blank) }
  // A unit cannot move under itself or anything below it.
  const below = (id: string): Set<string> => {
    const out = new Set([id])
    let grew = true
    while (grew) { grew = false; for (const u of units.data ?? []) if (u.parent_id && out.has(u.parent_id) && !out.has(u.id)) { out.add(u.id); grew = true } }
    return out
  }
  const excluded = editing ? below(editing.id) : new Set<string>()

  async function submit(e: FormEvent) {
    e.preventDefault()
    const body = editing ? { ...form, parent_id: form.parent_id || null } : { parent_id: form.parent_id || null, type: form.type, code: form.code, name: form.name }
    await create.mutateAsync(body).then(() => (editing ? stop() : setForm({ ...form, code: '', name: '' }))).catch(() => undefined)
  }
  const err = create.error instanceof ApiError ? create.error : null

  return (
    <>
      <PageHeader title="Organisation structure" description="Colleges, faculties, departments and administrative units. Moving a unit keeps its history and moves everything below it." />
      <div className="grid gap-6 lg:grid-cols-3">
        <Card title="Units" className="lg:col-span-2">
          {units.isLoading ? <Spinner /> : units.data?.length ? (
            <ul className="text-sm">
              {units.data.map(u => (
                <li key={u.id} className="flex items-center justify-between border-b border-line py-2 last:border-0" style={{ paddingLeft: `${u.depth * 1.25}rem` }}>
                  <span><span className="font-medium">{u.name}</span> <span className="text-muted">· {u.code} · {u.type?.name}</span></span>
                  <span className="flex items-center gap-3"><StatusBadge status={u.status} />{can('org_units.manage') && <button className="text-xs text-brand" onClick={() => edit(u)} aria-label={`Edit ${u.name}`}>Edit</button>}</span>
                </li>
              ))}
            </ul>
          ) : <p className="text-sm text-muted">No units yet. Start with the university itself.</p>}
        </Card>

        {can('org_units.manage') && (
          <Card title={editing ? `Edit ${editing.name}` : 'Add a unit'}>
            <form onSubmit={submit} className="space-y-3">
              {create.error && !err?.problem.errors && <ErrorNotice error={create.error} />}
              <SelectField label="Parent unit" value={form.parent_id} onChange={e => setForm({ ...form, parent_id: e.target.value })} error={err?.fieldError('parent_id')}>
                <option value="">None (top level)</option>
                {units.data?.filter(u => !excluded.has(u.id)).map(u => <option key={u.id} value={u.id}>{'— '.repeat(u.depth)}{u.name}</option>)}
              </SelectField>
              <SelectField label="Type" value={form.type} onChange={e => setForm({ ...form, type: e.target.value })} error={err?.fieldError('type')}>
                {types.data?.map(t => <option key={t.code} value={t.code}>{t.name}</option>)}
              </SelectField>
              <TextField label="Code" hint="Capital letters and digits, e.g. CSC" value={form.code} onChange={e => setForm({ ...form, code: e.target.value.toUpperCase() })} error={err?.fieldError('code')} required />
              <TextField label="Name" value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} error={err?.fieldError('name')} required />
              {editing && (
                <SelectField label="Status" value={form.status} onChange={e => setForm({ ...form, status: e.target.value })} error={err?.fieldError('status')}>
                  {['active', 'inactive', 'merged', 'dissolved'].map(s => <option key={s} value={s}>{s[0].toUpperCase() + s.slice(1)}</option>)}
                </SelectField>
              )}
              {editing && <p className="text-xs text-muted">Changes are kept in the unit's history and the audit trail. Moving a unit moves everything below it.</p>}
              <div className="flex gap-2"><Button type="submit" busy={create.isPending}>{editing ? 'Save changes' : 'Add unit'}</Button>{editing && <Button type="button" variant="ghost" onClick={stop}>Cancel</Button>}</div>
            </form>
          </Card>
        )}
      </div>
    </>
  )
}
