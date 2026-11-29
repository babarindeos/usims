import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, ErrorNotice, PageHeader, SelectField, Spinner, TextAreaField, TextField } from '../../design-system'
import { api } from '../../lib/api'
import type { OrgUnit, Programme } from '../../lib/types'
import { useMutate } from '../../lib/useMutate'
import { label } from '../academic/shared'
import type { GraduationConfig } from './types'

const KEY = [['graduation-config']]
const cell = 'w-full rounded border border-line px-2 py-1 text-sm'

function SchemeEditor({ initial, onDone }: { initial?: GraduationConfig['schemes'][number]; onDone: () => void }) {
  const [code, setCode] = useState(initial?.code ?? '')
  const [name, setName] = useState(initial?.name ?? '')
  const [classes, setClasses] = useState(initial?.classes ?? [{ name: 'Distinction', min_cgpa: 4.5 }, { name: 'Credit', min_cgpa: 3.5 }, { name: 'Pass', min_cgpa: 1.0 }])
  const save = useMutate<object>(initial ? 'PUT' : 'POST', initial ? `/degree-class-schemes/${initial.id}` : '/degree-class-schemes', KEY)
  return (
    <form className="space-y-3 rounded-md border border-line p-3" onSubmit={e => { e.preventDefault(); save.mutate({ ...(initial ? {} : { code }), name, classes }, { onSuccess: onDone }) }}>
      <div className="grid gap-3 sm:grid-cols-2">
        {!initial && <TextField label="Code" value={code} onChange={e => setCode(e.target.value)} required />}
        <TextField label="Name" value={name} onChange={e => setName(e.target.value)} required />
      </div>
      {classes.map((c, i) => (
        <div key={i} className="grid grid-cols-[1fr_6rem_auto] items-center gap-2">
          <input aria-label="Class name" className={cell} value={c.name} onChange={e => setClasses(classes.map((x, j) => j === i ? { ...x, name: e.target.value } : x))} />
          <input aria-label="Minimum CGPA" type="number" step="0.01" className={cell} value={c.min_cgpa} onChange={e => setClasses(classes.map((x, j) => j === i ? { ...x, min_cgpa: Number(e.target.value) } : x))} />
          <button type="button" className="text-xs text-bad" onClick={() => setClasses(classes.filter((_, j) => j !== i))}>Remove</button>
        </div>
      ))}
      <p className="text-xs text-muted">A graduate receives the highest class whose minimum CGPA they reach; below every minimum, the degree is unclassified.</p>
      <button type="button" className="text-sm text-brand" onClick={() => setClasses([...classes, { name: '', min_cgpa: 0 }])}>Add class</button>
      {save.error && <ErrorNotice error={save.error} />}
      <div className="flex gap-2"><Button type="submit" busy={save.isPending}>Save</Button><Button type="button" variant="ghost" onClick={onDone}>Cancel</Button></div>
    </form>
  )
}

function PolicyForm({ config, onDone }: { config: GraduationConfig; onDone: () => void }) {
  const programmes = useQuery({ queryKey: ['programmes', ''], queryFn: () => api<{ data: Programme[] }>('/programmes').then(r => r.data) })
  const [f, setF] = useState({ name: '', programme_id: '', degree_class_scheme_id: String(config.schemes.find(s => s.active)?.id ?? ''), min_cgpa: '1.00', min_semesters: '', require_fees_cleared: true })
  const save = useMutate<object>('POST', '/graduation-policies', KEY)
  return (
    <form className="grid gap-3 rounded-md border border-line p-3 sm:grid-cols-3" onSubmit={e => {
      e.preventDefault()
      save.mutate({ ...f, programme_id: f.programme_id || null, degree_class_scheme_id: Number(f.degree_class_scheme_id), min_cgpa: f.min_cgpa === '' ? null : Number(f.min_cgpa), min_semesters: f.min_semesters === '' ? null : Number(f.min_semesters) }, { onSuccess: onDone })
    }}>
      <TextField label="Name" value={f.name} onChange={e => setF({ ...f, name: e.target.value })} required />
      <SelectField label="Programme" value={f.programme_id} onChange={e => setF({ ...f, programme_id: e.target.value })}>
        <option value="">Every programme without its own policy</option>{programmes.data?.map(p => <option key={p.id} value={p.id}>{p.code}: {p.name}</option>)}
      </SelectField>
      <SelectField label="Degree classes" value={f.degree_class_scheme_id} onChange={e => setF({ ...f, degree_class_scheme_id: e.target.value })}>{config.schemes.filter(s => s.active).map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</SelectField>
      <TextField label="Minimum CGPA" value={f.min_cgpa} onChange={e => setF({ ...f, min_cgpa: e.target.value })} />
      <TextField label="Minimum semesters" type="number" value={f.min_semesters} onChange={e => setF({ ...f, min_semesters: e.target.value })} hint="Blank for no minimum" />
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.require_fees_cleared} onChange={e => setF({ ...f, require_fees_cleared: e.target.checked })} /> No unpaid fees</label>
      {save.error && <div className="sm:col-span-3"><ErrorNotice error={save.error} /></div>}
      <div className="flex gap-2 sm:col-span-3"><Button type="submit" busy={save.isPending}>Add policy</Button><Button type="button" variant="ghost" onClick={onDone}>Cancel</Button></div>
    </form>
  )
}

function UnitForm({ onDone }: { onDone: () => void }) {
  const units = useQuery({ queryKey: ['org-units'], queryFn: () => api<{ data: OrgUnit[] }>('/org-units').then(r => r.data) })
  const [f, setF] = useState({ code: '', name: '', target: 'fixed', org_unit_id: '', instructions: '' })
  const save = useMutate<object>('POST', '/graduation-clearance-units', KEY)
  return (
    <form className="grid gap-3 rounded-md border border-line p-3 sm:grid-cols-2" onSubmit={e => { e.preventDefault(); save.mutate({ ...f, org_unit_id: f.org_unit_id || null, instructions: f.instructions || null }, { onSuccess: onDone }) }}>
      <TextField label="Code" value={f.code} onChange={e => setF({ ...f, code: e.target.value })} required />
      <TextField label="Name" value={f.name} onChange={e => setF({ ...f, name: e.target.value })} required />
      <SelectField label="Cleared by" value={f.target} onChange={e => setF({ ...f, target: e.target.value })}>
        <option value="fixed">One office</option><option value="department">The student's department</option><option value="faculty">The student's faculty or college</option>
      </SelectField>
      {f.target === 'fixed' && <SelectField label="Office" value={f.org_unit_id} onChange={e => setF({ ...f, org_unit_id: e.target.value })} required><option value="">Choose</option>{units.data?.map(u => <option key={u.id} value={u.id}>{u.name}</option>)}</SelectField>}
      <TextAreaField className="sm:col-span-2" label="Instructions for students" value={f.instructions} onChange={e => setF({ ...f, instructions: e.target.value })} />
      {save.error && <div className="sm:col-span-2"><ErrorNotice error={save.error} /></div>}
      <div className="flex gap-2"><Button type="submit" busy={save.isPending}>Add office</Button><Button type="button" variant="ghost" onClick={onDone}>Cancel</Button></div>
    </form>
  )
}

function FormatsCard({ formats, manage }: { formats: GraduationConfig['formats']; manage: boolean }) {
  const [f, setF] = useState(formats)
  const save = useMutate<typeof f>('PUT', '/graduation-config/number-formats', KEY)
  const fields: [keyof typeof f, string, string][] = [['award', 'Award number', '{YEAR}, {SESSION}, {PROG}, {SEQ:n}'], ['certificate', 'Certificate number', '{YEAR}, {SESSION}, {PROG}, {SEQ:n}'], ['alumni', 'Alumni number', '{YEAR}, {SESSION}, {SEQ:n}']]
  return (
    <Card title="Number formats">
      <form className="grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); save.mutate(f) }}>
        {fields.map(([k, title, hint]) => <TextField key={k} label={title} value={f[k]} disabled={!manage} onChange={e => setF({ ...f, [k]: e.target.value })} hint={`Tokens: ${hint}`} />)}
        <p className="text-xs text-muted sm:col-span-3">{'{SEQ:4}'} is a running number padded to 4 digits; it restarts for each distinct prefix (for example each year or programme). Numbers already issued never change.</p>
        {save.error && <div className="sm:col-span-3"><ErrorNotice error={save.error} /></div>}
        {save.isSuccess && <p role="status" className="text-sm text-ok sm:col-span-3">Saved. New numbers will use these formats.</p>}
        {manage && <div><Button type="submit" busy={save.isPending}>Save formats</Button></div>}
      </form>
    </Card>
  )
}

export function GraduationConfigPage() {
  const { can } = useAuth()
  const manage = can('graduation.configure')
  const q = useQuery({ queryKey: ['graduation-config'], queryFn: () => api<{ data: GraduationConfig }>('/graduation-config').then(r => r.data) })
  const [editing, setEditing] = useState('')
  const togglePolicy = useMutate<{ id: number; active: boolean }>('PATCH', b => `/graduation-policies/${b.id}`, KEY)
  const toggleUnit = useMutate<{ id: number; active: boolean }>('PATCH', b => `/graduation-clearance-units/${b.id}`, KEY)
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  const c = q.data
  const done = () => setEditing('')
  return (
    <>
      <PageHeader title="Graduation configuration" description="Requirements per programme, how degrees are classified, and which offices clear graduands." />
      <div className="space-y-6">
        <Card title="Graduation requirements" actions={manage && editing !== 'policy' ? <Button variant="secondary" onClick={() => setEditing('policy')}>Add policy</Button> : undefined}>
          {editing === 'policy' && <div className="mb-3"><PolicyForm config={c} onDone={done} /></div>}
          {(togglePolicy.error || toggleUnit.error) && <ErrorNotice error={togglePolicy.error ?? toggleUnit.error} />}
          <p className="mb-2 text-xs text-muted">Every policy also requires the curriculum's credit units and compulsory courses, no failed or incomplete courses, and approved results for every registered course.</p>
          <table className="min-w-full text-sm">
            <thead><tr className="border-b border-line text-left text-xs uppercase text-muted"><th className="py-2">Policy</th><th>Programme</th><th>Classes</th><th>Min CGPA</th><th>Min semesters</th><th>Fees</th><th /></tr></thead>
            <tbody>{c.policies.map(p => (
              <tr key={p.id} className="border-b border-line last:border-0">
                <td className="py-2">{p.name}{!p.active && <span className="text-xs text-muted"> (inactive)</span>}</td><td>{p.programme?.code ?? 'Default'}</td>
                <td>{c.schemes.find(s => s.id === p.degree_class_scheme_id)?.name}</td><td>{p.min_cgpa ?? '–'}</td><td>{p.min_semesters ?? '–'}</td><td>{p.require_fees_cleared ? 'Must be cleared' : 'Not checked'}</td>
                <td>{manage && <button className="text-xs text-brand" onClick={() => togglePolicy.mutate({ id: p.id, active: !p.active })}>{p.active ? 'Deactivate' : 'Activate'}</button>}</td>
              </tr>
            ))}</tbody>
          </table>
        </Card>
        <Card title="Degree classes" actions={manage && editing !== 'scheme:new' ? <Button variant="secondary" onClick={() => setEditing('scheme:new')}>New scheme</Button> : undefined}>
          {editing === 'scheme:new' && <div className="mb-3"><SchemeEditor onDone={done} /></div>}
          <div className="grid gap-4 lg:grid-cols-2">
            {c.schemes.map(s => editing === `scheme:${s.id}` ? <SchemeEditor key={s.id} initial={s} onDone={done} /> : (
              <div key={s.id} className="rounded-md border border-line p-3">
                <div className="mb-2 flex justify-between"><b className="text-sm">{s.name}</b>{s.frozen ? <span className="text-xs text-muted">Used by awards, frozen</span> : manage && <button className="text-xs text-brand" onClick={() => setEditing(`scheme:${s.id}`)}>Edit</button>}</div>
                <ul className="text-xs">{s.classes.map(x => <li key={x.name}>{x.name}: CGPA {Number(x.min_cgpa).toFixed(2)} and above</li>)}</ul>
              </div>
            ))}
          </div>
        </Card>
        <FormatsCard formats={c.formats} manage={manage} />
        <Card title="Clearance offices" actions={manage && editing !== 'unit' ? <Button variant="secondary" onClick={() => setEditing('unit')}>Add office</Button> : undefined}>
          {editing === 'unit' && <div className="mb-3"><UnitForm onDone={done} /></div>}
          <ul className="divide-y divide-line text-sm">
            {c.units.map(u => (
              <li key={u.id} className="flex justify-between gap-3 py-2">
                <span><b>{u.name}</b> <span className="text-muted">· {u.target === 'fixed' ? u.org_unit?.name : `the student's ${label(u.target).toLowerCase()}`}</span>{!u.active && <span className="text-xs text-muted"> (not in use)</span>}
                  {u.instructions && <span className="block text-xs text-muted">{u.instructions}</span>}</span>
                {manage && <button className="text-xs text-brand" onClick={() => toggleUnit.mutate({ id: u.id, active: !u.active })}>{u.active ? 'Stop using' : 'Use again'}</button>}
              </li>
            ))}
          </ul>
          <p className="mt-2 text-xs text-muted">Changes apply to students nominated from now on.</p>
        </Card>
      </div>
    </>
  )
}
