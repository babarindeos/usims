import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, StatusBadge, TextField } from '../../design-system'
import { api, qs } from '../../lib/api'
import type { Paginated, Programme } from '../../lib/types'
import { useMutate } from '../../lib/useMutate'
import { LEVELS } from '../academic/shared'
import { naira } from './shared'
import { PURPOSES, type FeeSchedule, type Invoice } from './types'

export function InvoicesPage() {
  const { can } = useAuth()
  const [params] = useSearchParams()
  const [filters, setFilters] = useState({ q: '', status: '', purpose: '', schedule: '', adjustment: params.get('adjustment') ?? '' })
  const [page, setPage] = useState(1)
  const rows = useQuery({ queryKey: ['invoices', filters, page], queryFn: () => api<Paginated<Invoice>>(`/invoices${qs({ ...filters, page })}`) })
  const schedules = useQuery({ queryKey: ['fee-schedules', '', 'approved'], queryFn: () => api<{ data: FeeSchedule[] }>('/fee-schedules?status=approved').then(r => r.data) })
  const set = (k: string, v: string) => { setFilters({ ...filters, [k]: v }); setPage(1) }

  return (
    <>
      <PageHeader title="Invoices" description="Every charge raised for students and applicants. Invoices are never edited: waivers, late charges and cancellations are recorded against them." />
      {can('invoices.manage') && <GenerateCard schedules={schedules.data ?? []} />}
      <Card>
        {filters.adjustment && <p className="mb-3 text-sm">Showing the invoice for one waiver or scholarship request. <button className="text-brand" onClick={() => set('adjustment', '')}>Show all</button></p>}
        <div className="mb-3 grid gap-3 sm:grid-cols-4">
          <TextField label="Search" placeholder="Invoice no, matric no or name" value={filters.q} onChange={e => set('q', e.target.value)} />
          <SelectField label="Status" value={filters.status} onChange={e => set('status', e.target.value)}>
            <option value="">Any</option>{['unpaid', 'part_paid', 'paid', 'cancelled'].map(s => <option key={s} value={s}>{s.replace('_', ' ')}</option>)}
          </SelectField>
          <SelectField label="Purpose" value={filters.purpose} onChange={e => set('purpose', e.target.value)}>
            <option value="">Any</option>{Object.entries(PURPOSES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </SelectField>
          <SelectField label="Schedule" value={filters.schedule} onChange={e => set('schedule', e.target.value)}>
            <option value="">Any</option>{schedules.data?.map(s => <option key={s.id} value={s.id}>{s.name} ({s.session?.name})</option>)}
          </SelectField>
        </div>
        <DataTable rows={rows.data?.data} loading={rows.isLoading} rowKey={r => r.id} empty="No invoices match." columns={[
          { key: 'n', header: 'Invoice', render: r => <Link className="font-mono text-xs text-brand" to={`/finance/invoices/${r.id}`}>{r.invoice_no}</Link> },
          { key: 'p', header: 'Payer', render: r => <>{r.payer?.name}<span className="block text-xs text-muted">{r.student?.matric_no ?? r.payer?.person_no}</span></> },
          { key: 'd', header: 'For', render: r => <>{PURPOSES[r.purpose] ?? r.purpose}<span className="block text-xs text-muted">{r.description}</span></> },
          { key: 't', header: 'Total', render: r => naira(r.total), className: 'tabular-nums' },
          { key: 'b', header: 'Balance', render: r => naira(r.balance), className: 'tabular-nums' },
          { key: 'due', header: 'Due', render: r => formatDate(r.due_on) },
          { key: 's', header: 'Status', render: r => <StatusBadge status={r.status} /> },
        ]} />
        {rows.data?.meta && rows.data.meta.last_page > 1 && (
          <div className="mt-3 flex items-center gap-2 text-sm">
            <Button variant="ghost" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
            <span>Page {page} of {rows.data.meta.last_page} ({rows.data.meta.total})</span>
            <Button variant="ghost" disabled={page >= rows.data.meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
          </div>
        )}
      </Card>
    </>
  )
}

function GenerateCard({ schedules }: { schedules: FeeSchedule[] }) {
  const programmes = useQuery({ queryKey: ['programmes', 'all'], queryFn: () => api<{ data: Programme[] }>('/programmes').then(r => r.data), staleTime: 60_000 })
  const generate = useMutate<Record<string, unknown>, { data: { issued: number; skipped: { matric_no: string; reason: string }[] } }>('POST', '/invoices/generate', [['invoices']])
  const [form, setForm] = useState({ schedule_id: '', programme_id: '', level: '' })
  const result = generate.data?.data
  return (
    <Card title="Invoice students" className="mb-6">
      <p className="mb-3 text-sm text-muted">Raises the compulsory fees of an approved schedule for every active student who matches and has no invoice for it yet. Students add optional fees themselves from their portal.</p>
      <form className="grid gap-3 sm:grid-cols-4" onSubmit={e => { e.preventDefault(); generate.mutate({ schedule_id: form.schedule_id, programme_id: form.programme_id || null, level: form.level ? Number(form.level) : null }) }}>
        <SelectField label="Approved schedule" required value={form.schedule_id} onChange={e => setForm({ ...form, schedule_id: e.target.value })}>
          <option value="">Choose…</option>{schedules.map(s => <option key={s.id} value={s.id}>{s.name} v{s.version} ({s.session?.name})</option>)}
        </SelectField>
        <SelectField label="Programme" value={form.programme_id} onChange={e => setForm({ ...form, programme_id: e.target.value })}>
          <option value="">All in my scope</option>{programmes.data?.map(p => <option key={p.id} value={p.id}>{p.code}</option>)}
        </SelectField>
        <SelectField label="Level" value={form.level} onChange={e => setForm({ ...form, level: e.target.value })}>
          <option value="">All levels</option>{LEVELS.map(l => <option key={l} value={l}>{l}</option>)}
        </SelectField>
        <div className="flex items-end"><Button type="submit" busy={generate.isPending}>Generate invoices</Button></div>
      </form>
      <ErrorNotice error={generate.error} />
      {result && (
        <div className="mt-3 text-sm">
          <p>{result.issued} invoice(s) issued.</p>
          {result.skipped.length > 0 && <ul className="mt-1 list-disc pl-5 text-muted">{result.skipped.map(s => <li key={s.matric_no}>{s.matric_no}: {s.reason}</li>)}</ul>}
        </div>
      )}
    </Card>
  )
}
