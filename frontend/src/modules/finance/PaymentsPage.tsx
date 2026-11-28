import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, StatusBadge, TextField } from '../../design-system'
import { api, qs } from '../../lib/api'
import type { Paginated } from '../../lib/types'
import { useMutate } from '../../lib/useMutate'
import { askReason } from '../academic/shared'
import { naira } from './shared'
import { Field } from './ui'
import { GATEWAYS, PURPOSES, type Transaction } from './types'

export function PaymentsPage() {
  const [filters, setFilters] = useState({ q: '', status: '', gateway: '', reconciliation: '' })
  const [page, setPage] = useState(1)
  const rows = useQuery({ queryKey: ['payments', filters, page], queryFn: () => api<Paginated<Transaction>>(`/payments${qs({ ...filters, page })}`) })
  const set = (k: string, v: string) => { setFilters({ ...filters, [k]: v }); setPage(1) }
  return (
    <>
      <PageHeader title="Payments" description="Every payment attempt. Online payments are marked successful only after USIMS confirms them with the gateway; bank payments after a Bursary officer checks the statement." />
      <Card>
        <div className="mb-3 grid gap-3 sm:grid-cols-4">
          <TextField label="Search" placeholder="Reference, RRR, invoice or name" value={filters.q} onChange={e => set('q', e.target.value)} />
          <SelectField label="Status" value={filters.status} onChange={e => set('status', e.target.value)}>
            <option value="">Any</option>{['pending', 'successful', 'failed', 'partially_refunded', 'refunded'].map(s => <option key={s} value={s}>{s.replace('_', ' ')}</option>)}
          </SelectField>
          <SelectField label="Method" value={filters.gateway} onChange={e => set('gateway', e.target.value)}>
            <option value="">Any</option>{Object.entries(GATEWAYS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </SelectField>
          <SelectField label="Reconciliation" value={filters.reconciliation} onChange={e => set('reconciliation', e.target.value)}>
            <option value="">Any</option>{['unreconciled', 'matched', 'discrepancy'].map(s => <option key={s} value={s}>{s}</option>)}
          </SelectField>
        </div>
        <PaymentTable rows={rows.data?.data} loading={rows.isLoading} />
        {rows.data?.meta && rows.data.meta.last_page > 1 && (
          <div className="mt-3 flex items-center gap-2 text-sm">
            <Button variant="ghost" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
            <span>Page {page} of {rows.data.meta.last_page}</span>
            <Button variant="ghost" disabled={page >= rows.data.meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
          </div>
        )}
      </Card>
    </>
  )
}

function PaymentTable({ rows, loading }: { rows: Transaction[] | undefined; loading: boolean }) {
  return (
    <DataTable rows={rows} loading={loading} rowKey={r => r.id} empty="No payments match." columns={[
      { key: 'r', header: 'Reference', render: r => <Link className="font-mono text-xs text-brand" to={`/finance/payments/${r.id}`}>{r.reference}</Link> },
      { key: 'p', header: 'Payer', render: r => <>{r.payer?.name}<span className="block text-xs text-muted">{r.invoice?.invoice_no}</span></> },
      { key: 'g', header: 'Method', render: r => <>{GATEWAYS[r.gateway] ?? r.gateway}<span className="block font-mono text-xs text-muted">{r.gateway_reference}</span></> },
      { key: 'a', header: 'Amount', render: r => naira(r.amount_received ?? r.amount), className: 'tabular-nums' },
      { key: 'd', header: 'Date', render: r => formatDate(r.paid_at ?? r.paid_on ?? r.created_at) },
      { key: 's', header: 'Status', render: r => <StatusBadge status={r.status} /> },
    ]} />
  )
}

/** Bank payments waiting for a Bursary check against the statement, for every kind of invoice including admission fees. */
export function VerificationPage() {
  const key = ['payments', 'verification']
  const rows = useQuery({ queryKey: key, queryFn: () => api<Paginated<Transaction>>('/payments?gateway=bank&status=pending&per_page=200').then(r => r.data) })
  const review = useMutate<{ id: string; approve: boolean; remarks?: string | null }>('POST', b => `/payments/${b.id}/review`, [key, ['payments']])
  return (
    <>
      <PageHeader title="Bank payment verification" description="Payments recorded by payers (school fees, application and acceptance fees). Find each on the bank statement before verifying; the person who recorded a payment cannot verify it." />
      <Card>
        <ErrorNotice error={review.error} />
        <DataTable rows={rows.data} loading={rows.isLoading} rowKey={r => r.id} empty="No bank payments are waiting." columns={[
          { key: 'p', header: 'Payer', render: r => <>{r.payer?.name}<span className="block text-xs text-muted">{r.payer?.person_no}</span></> },
          { key: 'i', header: 'For', render: r => <>{PURPOSES[r.invoice?.purpose ?? ''] ?? r.invoice?.purpose}<span className="block text-xs text-muted">{r.invoice?.invoice_no}</span></> },
          { key: 'a', header: 'Amount', render: r => naira(r.amount), className: 'tabular-nums' },
          { key: 'r', header: 'Bank reference', render: r => <span className="font-mono text-xs">{r.gateway_reference}</span> },
          { key: 'd', header: 'Paid on', render: r => formatDate(r.paid_on) },
          { key: 'e', header: 'Evidence', render: r => (r.evidence ? <a className="text-brand" href={r.evidence.url} target="_blank" rel="noreferrer">View</a> : '—') },
          { key: 'x', header: '', render: r => (
            <div className="flex gap-1">
              <Button variant="secondary" busy={review.isPending && review.variables?.id === r.id && review.variables.approve} onClick={() => review.mutate({ id: r.id, approve: true })}>Verify</Button>
              <Button variant="ghost" onClick={() => { const m = askReason('Why can this payment not be verified? The payer is told.'); if (m) review.mutate({ id: r.id, approve: false, remarks: m }) }}>Reject</Button>
            </div>
          ) },
        ]} />
      </Card>
    </>
  )
}

export function PaymentDetailPage() {
  const { id } = useParams()
  const { can } = useAuth()
  const key = ['payment', id!]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: Transaction }>(`/payments/${id}`).then(r => r.data) })
  const verify = useMutate('POST', `/payments/${id}/verify`, [key, ['payments']])
  const review = useMutate<{ approve: boolean; remarks?: string | null }>('POST', `/payments/${id}/review`, [key, ['payments']])
  const refund = useMutate<{ amount: number; reason: string }>('POST', `/payments/${id}/refunds`, [key, ['refunds']])
  const [form, setForm] = useState({ amount: '', reason: '' })
  const t = q.data
  if (!t) return <ErrorNotice error={q.error} />
  const online = t.gateway !== 'bank'
  const refundable = ['successful', 'partially_refunded'].includes(t.status)

  return (
    <>
      <PageHeader title={`Payment ${t.reference}`} description={`${GATEWAYS[t.gateway] ?? t.gateway} · ${t.payer?.name ?? ''}`}
        actions={<div className="flex items-center gap-2"><StatusBadge status={t.status} />
          {online && t.status === 'pending' && can('payments.verify') && <Button variant="secondary" busy={verify.isPending} onClick={() => verify.mutate(undefined)}>Check with {GATEWAYS[t.gateway]}</Button>}
          {!online && t.status === 'pending' && can('payments.verify') && <>
            <Button busy={review.isPending} onClick={() => review.mutate({ approve: true })}>Verify</Button>
            <Button variant="ghost" onClick={() => { const m = askReason('Why can this payment not be verified?'); if (m) review.mutate({ approve: false, remarks: m }) }}>Reject</Button>
          </>}
        </div>} />
      <ErrorNotice error={verify.error ?? review.error} />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Card title="History">
            <DataTable rows={t.events} rowKey={e => `${e.at}${e.type}${e.result}`} empty="No events." columns={[
              { key: 'a', header: 'When', render: e => formatDate(e.at, true) },
              { key: 't', header: 'Event', render: e => <span className="capitalize">{e.type}</span> },
              { key: 'r', header: 'Result', render: e => e.result },
              { key: 's', header: 'Signature', render: e => (e.signature_valid === null ? '—' : e.signature_valid ? 'Valid' : 'Invalid') },
            ]} />
          </Card>
          {(t.refunds?.length || (refundable && can('refunds.request'))) && (
            <Card title="Refunds">
              <DataTable rows={t.refunds} rowKey={r => r.id} empty="No refunds." columns={[
                { key: 'a', header: 'Amount', render: r => naira(r.amount) },
                { key: 'r', header: 'Reason', render: r => r.reason },
                { key: 's', header: 'Status', render: r => <StatusBadge status={r.status} /> },
                { key: 'p', header: 'Paid out', render: r => r.processed_reference ?? '—' },
              ]} />
              {refundable && can('refunds.request') && (
                <form className="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-3" onSubmit={async e => { e.preventDefault(); await refund.mutateAsync({ amount: Number(form.amount), reason: form.reason }); setForm({ amount: '', reason: '' }) }}>
                  <TextField label="Amount (₦)" type="number" min="0.01" step="0.01" required value={form.amount} onChange={e => setForm({ ...form, amount: e.target.value })} />
                  <TextField label="Reason" required value={form.reason} onChange={e => setForm({ ...form, reason: e.target.value })} className="sm:col-span-2" />
                  <div className="sm:col-span-3"><ErrorNotice error={refund.error} /><Button type="submit" variant="secondary" busy={refund.isPending} className="mt-1">Request refund (goes to the Bursar)</Button></div>
                </form>
              )}
            </Card>
          )}
        </div>
        <Card title="Details">
          <dl className="space-y-3">
            {t.invoice && <Field label="Invoice"><Link className="text-brand" to={`/finance/invoices/${t.invoice.id}`}>{t.invoice.invoice_no}</Link> · {t.invoice.description}</Field>}
            <Field label="Amount">{naira(t.amount)}{t.amount_received !== null && t.amount_received !== t.amount && <> (received {naira(t.amount_received)})</>}</Field>
            {t.refunded_amount > 0 && <Field label="Refunded">{naira(t.refunded_amount)}</Field>}
            <Field label="Gateway reference"><span className="font-mono text-xs">{t.gateway_reference ?? '—'}</span></Field>
            {t.paid_on && <Field label="Paid on (payer)">{formatDate(t.paid_on)}</Field>}
            <Field label="Verified">{t.verified_at ? `${formatDate(t.verified_at, true)} by ${t.verified_by ?? t.verified_via}` : 'Not yet'}</Field>
            <Field label="Reconciliation"><StatusBadge status={t.reconciliation_status} /></Field>
            {t.remarks && <Field label="Remarks">{t.remarks}</Field>}
            {t.evidence && <Field label="Evidence"><a className="text-brand" href={t.evidence.url} target="_blank" rel="noreferrer">{t.evidence.name}</a></Field>}
            {t.receipt && <Field label="Receipt"><Link className="text-brand" to={`/receipts/${t.receipt.id}`}>{t.receipt.receipt_no}</Link></Field>}
          </dl>
        </Card>
      </div>
    </>
  )
}
