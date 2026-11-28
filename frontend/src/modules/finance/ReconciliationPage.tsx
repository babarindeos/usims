import { useState, type FormEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, StatusBadge } from '../../design-system'
import { api, upload } from '../../lib/api'
import { naira } from './shared'
import { GATEWAYS, type ReconLine, type ReconRun } from './types'

/** Upload a settlement report or bank statement (CSV) and see which payments it confirms. */
export function ReconciliationPage() {
  const runs = useQuery({ queryKey: ['reconciliation'], queryFn: () => api<{ data: ReconRun[] }>('/reconciliation').then(r => r.data) })
  const [selected, setSelected] = useState<string | null>(null)
  const [gateway, setGateway] = useState('bank')
  const [file, setFile] = useState<File | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const run = useQuery({ queryKey: ['reconciliation', selected], enabled: !!selected, queryFn: () => api<{ data: ReconRun & { lines: ReconLine[] } }>(`/reconciliation/${selected}`).then(r => r.data) })

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    if (!file) return
    setBusy(true); setError(null)
    try {
      const form = new FormData(); form.append('gateway', gateway); form.append('file', file)
      const res = await upload<{ data: ReconRun }>('/reconciliation', form)
      await runs.refetch(); setSelected(res.data.id)
    } catch (err) { setError(err) } finally { setBusy(false) }
  }

  return (
    <>
      <PageHeader title="Reconciliation" description="Matches a CSV settlement report against recorded payments. The file needs a header row with a reference (or RRR) column and an amount column; a date column is optional." />
      <Card title="Import a report" className="mb-6">
        <form onSubmit={submit} className="flex flex-wrap items-end gap-3">
          <SelectField label="Source" value={gateway} onChange={e => setGateway(e.target.value)}>
            {Object.entries(GATEWAYS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </SelectField>
          <div><label htmlFor="recon-file" className="mb-1 block text-sm font-medium">CSV file</label><input id="recon-file" type="file" accept=".csv,.txt" required className="text-sm" onChange={e => setFile(e.target.files?.[0] ?? null)} /></div>
          <Button type="submit" busy={busy}>Import and match</Button>
        </form>
        <div className="mt-2"><ErrorNotice error={error} /></div>
      </Card>
      <div className="grid gap-6 lg:grid-cols-3">
        <Card title="Past imports">
          <DataTable rows={runs.data} loading={runs.isLoading} rowKey={r => r.id} empty="Nothing imported yet." columns={[
            { key: 'f', header: 'File', render: r => <button className="text-left text-brand" onClick={() => setSelected(r.id)}>{r.file_name}<span className="block text-xs text-muted">{GATEWAYS[r.gateway]} · {formatDate(r.created_at, true)}</span></button> },
            { key: 'm', header: 'Matched', render: r => `${r.matched}/${r.rows_total}` },
          ]} />
        </Card>
        <Card title={run.data ? `${run.data.file_name}: ${run.data.matched} matched, ${run.data.discrepancies} to follow up` : 'Results'} className="lg:col-span-2">
          {!selected ? <p className="text-sm text-muted">Choose an import to see its lines.</p> : (
            <DataTable rows={run.data?.lines} loading={run.isLoading} rowKey={l => `${l.reference}${l.amount}`} columns={[
              { key: 'r', header: 'Reference', render: l => <span className="font-mono text-xs">{l.reference}</span> },
              { key: 'a', header: 'Amount', render: l => naira(l.amount) },
              { key: 'd', header: 'Date', render: l => formatDate(l.paid_on) },
              { key: 'o', header: 'Outcome', render: l => <><StatusBadge status={l.outcome} />{l.detail && <span className="block text-xs text-muted">{l.detail}</span>}</> },
              { key: 'p', header: 'Payment', render: l => (l.payment ? <a className="font-mono text-xs text-brand" href={`/finance/payments/${l.payment.id}`}>{l.payment.reference}</a> : '—') },
            ]} />
          )}
        </Card>
      </div>
    </>
  )
}
