import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, StatusBadge, TextField } from '../../design-system'
import { api } from '../../lib/api'
import { useMutate } from '../../lib/useMutate'
import { askReason } from '../academic/shared'
import { naira } from './shared'
import { Field } from './ui'
import { GATEWAYS, PURPOSES, type Invoice } from './types'

export function InvoiceDetailPage() {
  const { id } = useParams()
  const { can } = useAuth()
  const key = ['invoice', id!]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: Invoice }>(`/invoices/${id}`).then(r => r.data) })
  const cancel = useMutate<{ reason: string }>('POST', `/invoices/${id}/cancel`, [key, ['invoices']])
  const i = q.data
  if (!i) return <ErrorNotice error={q.error} />
  const open = i.status === 'unpaid' || i.status === 'part_paid'

  return (
    <>
      <PageHeader title={`Invoice ${i.invoice_no}`} description={`${PURPOSES[i.purpose] ?? i.purpose}: ${i.description}`}
        actions={<div className="flex items-center gap-2"><StatusBadge status={i.status} />
          {open && i.amount_paid === 0 && can('invoices.manage') && <Button variant="ghost" onClick={() => { const r = askReason('Why is this invoice being cancelled?'); if (r) cancel.mutate({ reason: r }) }}>Cancel invoice</Button>}
        </div>} />
      <ErrorNotice error={cancel.error} />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Card title="Charges">
            <InvoiceLines invoice={i} />
          </Card>
          <Card title="Payments">
            <DataTable rows={i.transactions} rowKey={t => t.id} empty="No payments yet." columns={[
              { key: 'r', header: 'Reference', render: t => <Link className="font-mono text-xs text-brand" to={`/finance/payments/${t.id}`}>{t.reference}</Link> },
              { key: 'g', header: 'Method', render: t => <>{GATEWAYS[t.gateway] ?? t.gateway}<span className="block font-mono text-xs text-muted">{t.gateway_reference}</span></> },
              { key: 'a', header: 'Amount', render: t => naira(t.amount_received ?? t.amount), className: 'tabular-nums' },
              { key: 'd', header: 'Date', render: t => formatDate(t.paid_at ?? t.paid_on ?? t.created_at) },
              { key: 's', header: 'Status', render: t => <StatusBadge status={t.status} /> },
              { key: 'rc', header: 'Receipt', render: t => (t.receipt ? <Link className="text-brand" to={`/receipts/${t.receipt.id}`}>{t.receipt.receipt_no}</Link> : '—') },
            ]} />
          </Card>
          {can('invoices.manage') && open && <AdjustmentCard invoice={i} />}
        </div>
        <Card title="Account">
          <dl className="space-y-3">
            <Field label="Payer">{i.payer?.name} <span className="text-muted">({i.payer?.person_no})</span></Field>
            {i.student && <Field label="Student"><Link className="text-brand" to={`/students/${i.student.id}`}>{i.student.matric_no}</Link> · {i.student.programme} · {i.student.level} level</Field>}
            <Field label="Session">{i.session ?? '—'}</Field>
            <Field label="Total">{naira(i.total)}</Field>
            <Field label="Paid">{naira(i.amount_paid)}</Field>
            <Field label="Balance"><span className="font-semibold">{naira(i.balance)}</span></Field>
            {open && <Field label="Next payment at least">{naira(i.minimum_payment ?? i.balance)}</Field>}
            <Field label="Due">{formatDate(i.due_on)}</Field>
            {i.installments.length > 0 && <Field label="Instalments">{i.installments.map(p => `${p.label} ${p.percent}%`).join(', ')}</Field>}
            <Field label="Issued">{formatDate(i.issued_at, true)}</Field>
            {i.cancelled_at && <Field label="Cancelled">{formatDate(i.cancelled_at)}: {i.cancel_reason}</Field>}
          </dl>
        </Card>
      </div>
    </>
  )
}

export function InvoiceLines({ invoice }: { invoice: Invoice }) {
  return (
    <>
      <DataTable rows={invoice.lines} rowKey={l => l.id} columns={[
        { key: 'd', header: 'Item', render: l => <>{l.description}<span className="block text-xs text-muted">{l.kind === 'charge' ? l.category : l.kind.replace('_', ' ')}{l.kind === 'charge' && !l.mandatory && ' · optional'}</span></> },
        { key: 'a', header: 'Amount', render: l => <span className={l.amount < 0 ? 'text-ok' : ''}>{naira(l.amount)}</span>, className: 'text-right tabular-nums' },
      ]} />
      <p className="mt-2 flex justify-between border-t border-line px-3 pt-2 text-sm font-medium"><span>Total</span><span className="tabular-nums">{naira(invoice.total)}</span></p>
    </>
  )
}

function AdjustmentCard({ invoice }: { invoice: Invoice }) {
  const request = useMutate<Record<string, unknown>>('POST', `/invoices/${invoice.id}/adjustments`, [['invoice', invoice.id]])
  const [form, setForm] = useState({ kind: 'waiver', amount: '', sponsor: '', reason: '' })
  return (
    <Card title="Waivers, scholarships and sponsorships">
      <DataTable rows={invoice.adjustments} rowKey={a => a.id} empty="None requested." columns={[
        { key: 'k', header: 'Kind', render: a => <span className="capitalize">{a.kind}</span> },
        { key: 'a', header: 'Amount', render: a => naira(a.amount) },
        { key: 'r', header: 'Reason', render: a => <>{a.reason}{a.sponsor && <span className="block text-xs text-muted">Sponsor: {a.sponsor}</span>}</> },
        { key: 'b', header: 'Requested', render: a => <>{a.requested_by}<span className="block text-xs text-muted">{formatDate(a.at)}</span></> },
        { key: 's', header: 'Status', render: a => <StatusBadge status={a.status} /> },
      ]} />
      <form className="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-4" onSubmit={async e => { e.preventDefault(); await request.mutateAsync({ ...form, amount: Number(form.amount), sponsor: form.sponsor || null }); setForm({ kind: 'waiver', amount: '', sponsor: '', reason: '' }) }}>
        <SelectField label="Kind" value={form.kind} onChange={e => setForm({ ...form, kind: e.target.value })}>
          {['waiver', 'scholarship', 'discount', 'sponsorship'].map(k => <option key={k} value={k}>{k}</option>)}
        </SelectField>
        <TextField label="Amount (₦)" type="number" min="0.01" step="0.01" required value={form.amount} onChange={e => setForm({ ...form, amount: e.target.value })} />
        <TextField label="Sponsor (if any)" value={form.sponsor} onChange={e => setForm({ ...form, sponsor: e.target.value })} />
        <TextField label="Reason or approval letter" required value={form.reason} onChange={e => setForm({ ...form, reason: e.target.value })} />
        <div className="sm:col-span-4"><ErrorNotice error={request.error} /><Button type="submit" variant="secondary" busy={request.isPending} className="mt-1">Request (goes to the Bursar)</Button></div>
      </form>
    </Card>
  )
}
