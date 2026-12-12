import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, ErrorNotice, PageHeader, SelectField, Spinner, TextField } from '../../design-system'
import { api } from '../../lib/api'
import type { Programme } from '../../lib/types'
import { useMutate } from '../../lib/useMutate'
import type { Band, ResultsConfig } from './types'

const KEY = [['results-config']]
const cell = 'w-full rounded border border-line px-2 py-1 text-sm'

function ScaleEditor({ initial, onDone }: { initial?: ResultsConfig['scales'][number]; onDone: () => void }) {
  const [code, setCode] = useState(initial?.code ?? '')
  const [name, setName] = useState(initial?.name ?? '')
  const [bands, setBands] = useState<Band[]>(initial?.bands ?? [{ grade: 'P', min_score: 40, max_score: 100, point: 1, passed: true }, { grade: 'F', min_score: 0, max_score: 39, point: 0, passed: false }])
  const save = useMutate<object>(initial ? 'PUT' : 'POST', initial ? `/grading-scales/${initial.id}` : '/grading-scales', KEY)
  const setBand = (i: number, patch: Partial<Band>) => setBands(bands.map((b, j) => j === i ? { ...b, ...patch } : b))
  return (
    <form className="space-y-3 rounded-md border border-line p-3" onSubmit={e => { e.preventDefault(); save.mutate({ ...(initial ? {} : { code }), name, bands }, { onSuccess: onDone }) }}>
      <div className="grid gap-3 sm:grid-cols-2">
        {!initial && <TextField label="Code" value={code} onChange={e => setCode(e.target.value)} required />}
        <TextField label="Name" value={name} onChange={e => setName(e.target.value)} required />
      </div>
      <table className="text-sm">
        <thead><tr className="text-left text-xs text-muted"><th>Grade</th><th>From</th><th>To</th><th>Point</th><th>Pass</th><th /></tr></thead>
        <tbody>
          {bands.map((b, i) => (
            <tr key={i}>
              <td className="pr-2"><input aria-label="Grade" className={cell} value={b.grade} onChange={e => setBand(i, { grade: e.target.value })} /></td>
              <td className="pr-2"><input aria-label="From" type="number" className={cell} value={b.min_score} onChange={e => setBand(i, { min_score: Number(e.target.value) })} /></td>
              <td className="pr-2"><input aria-label="To" type="number" className={cell} value={b.max_score} onChange={e => setBand(i, { max_score: Number(e.target.value) })} /></td>
              <td className="pr-2"><input aria-label="Point" type="number" step="0.01" className={cell} value={b.point} onChange={e => setBand(i, { point: Number(e.target.value) })} /></td>
              <td className="pr-2"><input aria-label="Pass" type="checkbox" checked={b.passed} onChange={e => setBand(i, { passed: e.target.checked })} /></td>
              <td><button type="button" className="text-xs text-bad" onClick={() => setBands(bands.filter((_, j) => j !== i))}>Remove</button></td>
            </tr>
          ))}
        </tbody>
      </table>
      <button type="button" className="text-sm text-brand" onClick={() => setBands([...bands, { grade: '', min_score: 0, max_score: 0, point: 0, passed: false }])}>Add band</button>
      {save.error && <ErrorNotice error={save.error} />}
      <div className="flex gap-2"><Button type="submit" busy={save.isPending}>Save scale</Button><Button type="button" variant="ghost" onClick={onDone}>Cancel</Button></div>
    </form>
  )
}

type Component = { code: string; name: string; max_score: number }

function SchemeEditor({ initial, onDone }: { initial?: ResultsConfig['schemes'][number]; onDone: () => void }) {
  const [code, setCode] = useState(initial?.code ?? '')
  const [name, setName] = useState(initial?.name ?? '')
  const [components, setComponents] = useState<Component[]>(initial?.components ?? [{ code: 'CA', name: 'Continuous assessment', max_score: 40 }, { code: 'EXAM', name: 'Examination', max_score: 60 }])
  const save = useMutate<object>(initial ? 'PUT' : 'POST', initial ? `/assessment-schemes/${initial.id}` : '/assessment-schemes', KEY)
  const set = (i: number, patch: Partial<Component>) => setComponents(components.map((c, j) => j === i ? { ...c, ...patch } : c))
  const total = components.reduce((s, c) => s + Number(c.max_score || 0), 0)
  return (
    <form className="space-y-3 rounded-md border border-line p-3" onSubmit={e => { e.preventDefault(); save.mutate({ ...(initial ? {} : { code }), name, components }, { onSuccess: onDone }) }}>
      <div className="grid gap-3 sm:grid-cols-2">
        {!initial && <TextField label="Code" value={code} onChange={e => setCode(e.target.value)} required />}
        <TextField label="Name" value={name} onChange={e => setName(e.target.value)} required />
      </div>
      {components.map((c, i) => (
        <div key={i} className="grid grid-cols-[6rem_1fr_5rem_auto] items-center gap-2">
          <input aria-label="Component code" className={cell} value={c.code} onChange={e => set(i, { code: e.target.value })} />
          <input aria-label="Component name" className={cell} value={c.name} onChange={e => set(i, { name: e.target.value })} />
          <input aria-label="Maximum" type="number" className={cell} value={c.max_score} onChange={e => set(i, { max_score: Number(e.target.value) })} />
          <button type="button" className="text-xs text-bad" onClick={() => setComponents(components.filter((_, j) => j !== i))}>Remove</button>
        </div>
      ))}
      <p className={`text-sm ${total === 100 ? 'text-muted' : 'text-bad'}`}>Maximums add up to {total}; they must add up to 100.</p>
      <button type="button" className="text-sm text-brand" onClick={() => setComponents([...components, { code: '', name: '', max_score: 0 }])}>Add component</button>
      {save.error && <ErrorNotice error={save.error} />}
      <div className="flex gap-2"><Button type="submit" busy={save.isPending}>Save scheme</Button><Button type="button" variant="ghost" onClick={onDone}>Cancel</Button></div>
    </form>
  )
}

function PolicyForm({ config, onDone }: { config: ResultsConfig; onDone: () => void }) {
  const programmes = useQuery({ queryKey: ['programmes', ''], queryFn: () => api<{ data: Programme[] }>('/programmes').then(r => r.data) })
  const [form, setForm] = useState({ name: '', programme_id: '', grading_scale_id: String(config.scales.find(s => s.active)?.id ?? ''), assessment_scheme_id: String(config.schemes.find(s => s.active)?.id ?? ''), probation_below: '1.5', withdrawal_below: '1.0' })
  const save = useMutate<object>('POST', '/result-policies', KEY)
  const set = (k: keyof typeof form, v: string) => setForm({ ...form, [k]: v })
  return (
    <form className="grid gap-3 rounded-md border border-line p-3 sm:grid-cols-3" onSubmit={e => {
      e.preventDefault()
      save.mutate({ ...form, programme_id: form.programme_id || null, grading_scale_id: Number(form.grading_scale_id), assessment_scheme_id: Number(form.assessment_scheme_id), probation_below: form.probation_below === '' ? null : Number(form.probation_below), withdrawal_below: form.withdrawal_below === '' ? null : Number(form.withdrawal_below) }, { onSuccess: onDone })
    }}>
      <TextField label="Name" value={form.name} onChange={e => set('name', e.target.value)} required />
      <SelectField label="Programme" value={form.programme_id} onChange={e => set('programme_id', e.target.value)}>
        <option value="">Every programme without its own policy</option>
        {programmes.data?.map(p => <option key={p.id} value={p.id}>{p.code}: {p.name}</option>)}
      </SelectField>
      <SelectField label="Grading scale" value={form.grading_scale_id} onChange={e => set('grading_scale_id', e.target.value)}>
        {config.scales.filter(s => s.active).map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
      </SelectField>
      <SelectField label="Assessment scheme" value={form.assessment_scheme_id} onChange={e => set('assessment_scheme_id', e.target.value)}>
        {config.schemes.filter(s => s.active).map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
      </SelectField>
      <TextField label="Probation below CGPA" value={form.probation_below} onChange={e => set('probation_below', e.target.value)} />
      <TextField label="Advise withdrawal below CGPA" value={form.withdrawal_below} onChange={e => set('withdrawal_below', e.target.value)} />
      {save.error && <div className="sm:col-span-3"><ErrorNotice error={save.error} /></div>}
      <div className="flex gap-2 sm:col-span-3"><Button type="submit" busy={save.isPending}>Add policy</Button><Button type="button" variant="ghost" onClick={onDone}>Cancel</Button></div>
    </form>
  )
}

/** Grading scales, assessment schemes and per-programme result policies. Used ones are frozen so approved grades stay explainable. */
export function ResultsConfigPage() {
  const { can } = useAuth()
  const manage = can('results.configure')
  const q = useQuery({ queryKey: ['results-config'], queryFn: () => api<{ data: ResultsConfig }>('/results-config').then(r => r.data) })
  const [editing, setEditing] = useState<string>('')
  const toggle = useMutate<{ id: number; active: boolean }>('PATCH', b => `/result-policies/${b.id}`, KEY)
  if (q.isLoading) return <Spinner />
  if (!q.data) return <ErrorNotice error={q.error} />
  const c = q.data
  const done = () => setEditing('')
  return (
    <>
      <PageHeader title="Results configuration" description="How scores become grades, and the CGPA thresholds for probation and withdrawal. A scale or scheme that graded approved results is frozen; create a new one and point the policy at it." />
      <div className="space-y-6">
        <Card title="Result policies" actions={manage && editing !== 'policy' ? <Button variant="secondary" onClick={() => setEditing('policy')}>Add policy</Button> : undefined}>
          {editing === 'policy' && <div className="mb-3"><PolicyForm config={c} onDone={done} /></div>}
          {toggle.error && <ErrorNotice error={toggle.error} />}
          <table className="min-w-full text-sm">
            <thead><tr className="border-b border-line text-left text-xs uppercase text-muted"><th className="py-2">Policy</th><th>Programme</th><th>Scale</th><th>Scheme</th><th>Probation</th><th>Withdrawal</th><th /></tr></thead>
            <tbody>
              {c.policies.map(p => (
                <tr key={p.id} className="border-b border-line last:border-0">
                  <td className="py-2">{p.name}{!p.active && <span className="ml-1 text-xs text-muted">(inactive)</span>}</td>
                  <td>{p.programme?.code ?? 'Default'}</td>
                  <td>{c.scales.find(s => s.id === p.grading_scale_id)?.name}</td>
                  <td>{c.schemes.find(s => s.id === p.assessment_scheme_id)?.name}</td>
                  <td>{p.probation_below ?? '–'}</td><td>{p.withdrawal_below ?? '–'}</td>
                  <td>{manage && <button className="text-xs text-brand" onClick={() => toggle.mutate({ id: p.id, active: !p.active })}>{p.active ? 'Deactivate' : 'Activate'}</button>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </Card>

        <Card title="Grading scales" actions={manage && editing !== 'scale:new' ? <Button variant="secondary" onClick={() => setEditing('scale:new')}>New scale</Button> : undefined}>
          {editing === 'scale:new' && <div className="mb-3"><ScaleEditor onDone={done} /></div>}
          <div className="grid gap-4 lg:grid-cols-2">
            {c.scales.map(s => editing === `scale:${s.id}` ? <ScaleEditor key={s.id} initial={s} onDone={done} /> : (
              <div key={s.id} className="rounded-md border border-line p-3">
                <div className="mb-2 flex items-center justify-between"><b className="text-sm">{s.name} <span className="font-mono text-xs text-muted">{s.code}</span></b>
                  {s.frozen ? <span className="text-xs text-muted">In use, frozen</span> : manage && <button className="text-xs text-brand" onClick={() => setEditing(`scale:${s.id}`)}>Edit</button>}</div>
                <ul className="grid grid-cols-3 gap-1 text-xs">{s.bands.map(b => <li key={b.grade}><b>{b.grade}</b> {b.min_score}–{b.max_score} · {b.point} pt{!b.passed && ' · fail'}</li>)}</ul>
              </div>
            ))}
          </div>
        </Card>

        <Card title="Assessment schemes" actions={manage && editing !== 'scheme:new' ? <Button variant="secondary" onClick={() => setEditing('scheme:new')}>New scheme</Button> : undefined}>
          {editing === 'scheme:new' && <div className="mb-3"><SchemeEditor onDone={done} /></div>}
          <div className="grid gap-4 lg:grid-cols-2">
            {c.schemes.map(s => editing === `scheme:${s.id}` ? <SchemeEditor key={s.id} initial={s} onDone={done} /> : (
              <div key={s.id} className="rounded-md border border-line p-3">
                <div className="mb-2 flex items-center justify-between"><b className="text-sm">{s.name} <span className="font-mono text-xs text-muted">{s.code}</span></b>
                  {s.frozen ? <span className="text-xs text-muted">In use, frozen</span> : manage && <button className="text-xs text-brand" onClick={() => setEditing(`scheme:${s.id}`)}>Edit</button>}</div>
                <ul className="text-xs">{s.components.map(x => <li key={x.code}>{x.name} ({x.code}): {x.max_score}</li>)}</ul>
              </div>
            ))}
          </div>
        </Card>
      </div>
    </>
  )
}
