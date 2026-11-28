import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQueryClient } from '@tanstack/react-query'
import { Button, Card, ErrorNotice, formatDate, StatusBadge } from '../../design-system'
import { api } from '../../lib/api'
import { Field } from '../finance/ui'
import type { Remark, ResultSheet } from './types'

type Draft = Record<string, { scores: Record<string, string>; remark: Remark | '' }>

const draftOf = (sheet: ResultSheet): Draft =>
  Object.fromEntries(sheet.entries.map(e => [e.student_id, {
    scores: Object.fromEntries(sheet.scheme.components.map(c => [c.code, e.scores[c.code] === undefined ? '' : String(e.scores[c.code])])),
    remark: e.remark ?? '',
  }]))

/** Grade a row locally with the sheet's scale so the lecturer sees the outcome before saving. The server grades again on save. */
function preview(sheet: ResultSheet, row: Draft[string]): { total: number | null; grade: string | null; error: string | null } {
  if (row.remark === 'incomplete') return { total: null, grade: 'I', error: null }
  let total = 0
  let complete = true
  for (const c of sheet.scheme.components) {
    const raw = row.scores[c.code]
    if (raw === '' || raw === undefined) { complete = false; continue }
    const n = Number(raw)
    if (Number.isNaN(n) || n < 0 || n > c.max) return { total: null, grade: null, error: `${c.name} is out of ${c.max}` }
    total += n
  }
  if (!complete && row.remark !== 'absent') return { total: null, grade: null, error: null }
  const rounded = Math.round(total)
  const band = sheet.scale.bands.find(b => rounded >= b.min_score && rounded <= b.max_score)
  return { total: Math.round(total * 100) / 100, grade: band?.grade ?? null, error: null }
}

/** A result sheet: the score grid (editable by the course's lecturers while draft or returned), grade spread and approval history. */
export function SheetView({ sheet, queryKey }: { sheet: ResultSheet; queryKey: unknown[] }) {
  const client = useQueryClient()
  const [draft, setDraft] = useState<Draft>(() => draftOf(sheet))
  const [busy, setBusy] = useState<'' | 'save' | 'submit' | 'publish'>('')
  const [error, setError] = useState<unknown>(null)
  const [note, setNote] = useState('')
  const editable = sheet.can.enter
  const missing = sheet.entries.filter(e => e.grade === null).length

  const run = async (kind: 'save' | 'submit' | 'publish') => {
    setBusy(kind); setError(null); setNote('')
    try {
      if (kind === 'publish') {
        await api('/result-sheets/publish', { method: 'POST', body: { sheets: [sheet.id] } })
        setNote('Published. Students can now see these results.')
        await client.invalidateQueries({ queryKey })
      } else {
        const rows = Object.entries(draft).map(([student_id, r]) => ({ student_id, remark: r.remark || null, scores: Object.fromEntries(Object.entries(r.scores).filter(([, v]) => v !== '').map(([k, v]) => [k, Number(v)])) }))
        let data = (await api<{ data: ResultSheet }>(`/offerings/${sheet.offering.id}/results`, { method: 'PUT', body: { rows } })).data
        if (kind === 'submit') data = (await api<{ data: ResultSheet }>(`/offerings/${sheet.offering.id}/results/submit`, { method: 'POST' })).data
        client.setQueryData(queryKey, data)
        setNote(kind === 'submit' ? 'Submitted for review. The sheet is locked until it is approved or returned to you.' : 'Saved.')
      }
    } catch (e) {
      setError(e)
    } finally {
      setBusy('')
    }
  }

  const set = (student: string, patch: Partial<Draft[string]>) => setDraft(d => ({ ...d, [student]: { ...d[student], ...patch } }))

  return (
    <div className="space-y-6">
      <Card title={`${sheet.offering.code}: ${sheet.offering.title}`} actions={<StatusBadge status={sheet.status} />}>
        <dl className="grid gap-3 sm:grid-cols-4">
          <Field label="Session">{sheet.offering.session}, {sheet.offering.semester}</Field>
          <Field label="Department">{sheet.offering.department ?? 'Not set'}</Field>
          <Field label="Units and group">{sheet.offering.units} units, group {sheet.offering.group}</Field>
          <Field label="Assessment">{sheet.scheme.name}: {sheet.scheme.components.map(c => `${c.name} ${c.max}`).join(', ')}</Field>
          <Field label="Submitted">{sheet.submitted ? `${formatDate(sheet.submitted.at, true)} by ${sheet.submitted.by ?? 'unknown'}` : 'Not yet'}</Field>
          <Field label="Approved">{sheet.approved_at ? formatDate(sheet.approved_at, true) : 'Not yet'}</Field>
          <Field label="Published">{sheet.published_at ? formatDate(sheet.published_at, true) : 'Not yet'}</Field>
          <Field label="Grading">{sheet.scale.name}</Field>
        </dl>
      </Card>

      <Card title={`Scores (${sheet.entries.length} students)`} actions={editable ? (
        <div className="flex gap-2">
          <Button variant="secondary" busy={busy === 'save'} disabled={!!busy} onClick={() => run('save')}>Save</Button>
          <Button busy={busy === 'submit'} disabled={!!busy} onClick={() => run('submit')}>Save and submit</Button>
        </div>
      ) : sheet.can.publish ? <Button busy={busy === 'publish'} onClick={() => run('publish')}>Publish to students</Button> : undefined}>
        {editable && <p className="mb-3 text-sm text-muted">Enter each component, or mark the student absent (graded on what was scored) or incomplete (grade I until resolved). Every student needs a grade before you submit.</p>}
        {!editable && sheet.status === 'draft' && <p className="mb-3 text-sm text-muted">The lecturer has not submitted this sheet yet. {missing} student(s) have no grade.</p>}
        {note && <p className="mb-3 rounded-md border border-ok/30 bg-ok/5 px-3 py-2 text-sm" role="status">{note}</p>}
        {!!error && <div className="mb-3"><ErrorNotice error={error} /></div>}
        {sheet.entries.length === 0 ? <p className="text-sm text-muted">No students are registered on this course.</p> : (
          <div className="overflow-x-auto">
            <table className="min-w-full text-sm">
              <thead>
                <tr className="border-b border-line text-left text-xs uppercase tracking-wide text-muted">
                  <th className="py-2 pr-3">Student</th>
                  {sheet.scheme.components.map(c => <th key={c.code} className="px-2 py-2">{c.name} <span className="normal-case">/{c.max}</span></th>)}
                  <th className="px-2 py-2">Remark</th><th className="px-2 py-2">Total</th><th className="px-2 py-2">Grade</th>
                </tr>
              </thead>
              <tbody>
                {sheet.entries.map(e => {
                  const row = draft[e.student_id]
                  const p = editable && row ? preview(sheet, row) : { total: e.total, grade: e.grade, error: null }
                  return (
                    <tr key={e.student_id} className="border-b border-line last:border-0">
                      <td className="py-2 pr-3"><span className="block">{e.name}</span><span className="font-mono text-xs text-muted">{e.matric_no}</span></td>
                      {sheet.scheme.components.map(c => (
                        <td key={c.code} className="px-2 py-1">
                          {editable && row ? (
                            <input aria-label={`${c.name} for ${e.matric_no}`} inputMode="decimal" className="w-16 rounded border border-line px-2 py-1 tabular-nums" value={row.scores[c.code] ?? ''}
                              onChange={ev => set(e.student_id, { scores: { ...row.scores, [c.code]: ev.target.value } })} />
                          ) : <span className="tabular-nums">{e.scores[c.code] ?? '–'}</span>}
                        </td>
                      ))}
                      <td className="px-2 py-1">
                        {editable && row ? (
                          <select aria-label={`Remark for ${e.matric_no}`} className="rounded border border-line px-1 py-1" value={row.remark} onChange={ev => set(e.student_id, { remark: ev.target.value as Remark | '' })}>
                            <option value="">None</option><option value="absent">Absent</option><option value="incomplete">Incomplete</option>
                          </select>
                        ) : e.remark ?? ''}
                      </td>
                      <td className="px-2 py-1 tabular-nums">{p.total ?? '–'}</td>
                      <td className="px-2 py-1 font-medium">{p.error ? <span className="text-xs font-normal text-bad">{p.error}</span> : p.grade ?? <span className="text-muted">–</span>}</td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      <div className="grid gap-6 lg:grid-cols-2">
        <Card title="Grade spread">
          {Object.keys(sheet.distribution).length === 0 ? <p className="text-sm text-muted">No grades yet.</p> : (
            <ul className="space-y-1 text-sm">
              {sheet.scale.bands.map(b => b.grade).concat(Object.keys(sheet.distribution).filter(g => !sheet.scale.bands.some(b => b.grade === g))).map(g => (
                <li key={g} className="grid grid-cols-[2rem_1fr_2rem] items-center gap-3">
                  <span className="font-medium">{g}</span>
                  <span className="h-2 rounded bg-canvas"><span className="block h-2 rounded bg-brand" style={{ width: `${((sheet.distribution[g] ?? 0) / Math.max(sheet.entries.length, 1)) * 100}%` }} /></span>
                  <span className="tabular-nums">{sheet.distribution[g] ?? 0}</span>
                </li>
              ))}
            </ul>
          )}
        </Card>
        <Card title="Approval" actions={sheet.workflow ? <Link className="text-sm text-brand" to={`/approvals/${sheet.workflow.id}`}>{sheet.workflow.reference}</Link> : undefined}>
          {!sheet.workflow ? <p className="text-sm text-muted">Not submitted yet.</p> : (
            <>
              <p className="mb-2 text-sm">{sheet.workflow.status === 'in_progress' ? `With ${sheet.workflow.current_stage ?? 'the next stage'}.` : `Workflow ${sheet.workflow.status.replace('_', ' ')}.`}</p>
              <ul className="space-y-2 text-sm">
                {sheet.workflow.actions.map((a, i) => (
                  <li key={i}><span className="font-medium">{a.action}</span> {a.stage && <>at {a.stage}</>} by {a.by ?? 'unknown'} <span className="text-muted">{formatDate(a.at, true)}</span>{a.remarks && <span className="block text-muted">“{a.remarks}”</span>}</li>
                ))}
              </ul>
            </>
          )}
        </Card>
      </div>
    </div>
  )
}
