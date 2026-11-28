import { useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, Spinner, StatusBadge, TextField } from '../../design-system'
import { api, ApiError, upload } from '../../lib/api'
import { useMutate } from '../../lib/useMutate'
import { InvoiceLines } from './InvoiceDetailPage'
import { naira } from './shared'
import { GATEWAYS, PURPOSES, type Invoice, type MyFinance, type Requestable, type Transaction } from './types'

/** The payer's own account: invoices, fees they can request, and a running statement. */
export function MyFeesPage() {
  const q = useQuery({ queryKey: ['my-finance'], queryFn: () => api<{ data: MyFinance }>('/my/finance').then(r => r.data) })
  const d = q.data
  if (!d) return q.error ? <ErrorNotice error={q.error} /> : <Spinner />
  return (
    <>
      <PageHeader title="My fees and payments" description={d.student ? `${d.student.matric_no} · ${d.student.programme} · ${d.student.level} level` : 'Your invoices and payments.'} />
      {d.requestable.map(r => <RequestCard key={r.id} r={r} />)}
      <Card title="Invoices" className="mb-6">
        <DataTable rows={d.invoices} rowKey={i => i.id} empty="You have no invoices yet." columns={[
          { key: 'n', header: 'Invoice', render: i => <Link className="font-mono text-xs text-brand" to={`/fees/invoices/${i.id}`}>{i.invoice_no}</Link> },
          { key: 'd', header: 'For', render: i => <>{PURPOSES[i.purpose] ?? i.purpose}<span className="block text-xs text-muted">{i.description}</span></> },
          { key: 't', header: 'Total', render: i => naira(i.total), className: 'tabular-nums' },
          { key: 'b', header: 'Balance', render: i => naira(i.balance), className: 'tabular-nums' },
          { key: 'due', header: 'Due', render: i => formatDate(i.due_on) },
          { key: 's', header: 'Status', render: i => <StatusBadge status={i.status} /> },
          { key: 'x', header: '', render: i => ['unpaid', 'part_paid'].includes(i.status) && <Link className="text-sm font-medium text-brand" to={`/fees/invoices/${i.id}`}>Pay</Link> },
        ]} />
      </Card>
      <Card title="Statement">
        <DataTable rows={d.statement} rowKey={e => e.id} empty="No entries yet." columns={[
          { key: 'd', header: 'Date', render: e => formatDate(e.date) },
          { key: 's', header: 'Description', render: e => <>{e.description}<span className="block text-xs text-muted">{e.invoice_no}</span></> },
          { key: 'dr', header: 'Charge', render: e => (e.debit ? naira(e.debit) : ''), className: 'text-right tabular-nums' },
          { key: 'cr', header: 'Payment', render: e => (e.credit ? naira(e.credit) : ''), className: 'text-right tabular-nums' },
          { key: 'b', header: 'Balance', render: e => naira(e.balance), className: 'text-right tabular-nums' },
        ]} />
      </Card>
    </>
  )
}

function RequestCard({ r }: { r: Requestable }) {
  const navigate = useNavigate()
  const [optional, setOptional] = useState<number[]>([])
  const create = useMutate<{ schedule_id: string; optional_lines: number[] }, { data: Invoice }>('POST', '/my/invoices', [['my-finance']])
  const total = r.lines.filter(l => l.mandatory || optional.includes(l.id)).reduce((t, l) => t + l.amount, 0)
  return (
    <Card title={`${r.name}, ${r.session}`} className="mb-6">
      <p className="mb-3 text-sm text-muted">These fees apply to you{r.due_on && <> and are due by {formatDate(r.due_on)}</>}. Tick any optional items you want, then generate your invoice.</p>
      <ul className="space-y-1 text-sm">
        {r.lines.map(l => (
          <li key={l.id} className="flex items-center justify-between gap-3">
            <label className="flex items-center gap-2">
              {l.mandatory ? <span className="inline-block w-4" aria-hidden /> : <input type="checkbox" checked={optional.includes(l.id)} onChange={e => setOptional(e.target.checked ? [...optional, l.id] : optional.filter(x => x !== l.id))} />}
              {l.item}{!l.mandatory && <span className="text-xs text-muted">(optional)</span>}
            </label>
            <span className="tabular-nums">{naira(l.amount)}</span>
          </li>
        ))}
      </ul>
      <p className="mt-2 flex justify-between border-t border-line pt-2 text-sm font-medium"><span>Total</span><span>{naira(total)}</span></p>
      {r.installments.length > 0 && <p className="mt-1 text-xs text-muted">You may pay in instalments: {r.installments.map(p => `${p.label} ${p.percent}%`).join(', ')}.</p>}
      <ErrorNotice error={create.error} />
      <Button className="mt-3" busy={create.isPending} onClick={async () => { const res = await create.mutateAsync({ schedule_id: r.id, optional_lines: optional }); navigate(`/fees/invoices/${res.data.id}`) }}>Generate invoice</Button>
    </Card>
  )
}

export function MyInvoicePage() {
  const { id } = useParams()
  const key = ['my-invoice', id!]
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: Invoice }>(`/my/invoices/${id}`).then(r => r.data) })
  const i = q.data
  if (!i) return q.error ? <ErrorNotice error={q.error} /> : <Spinner />
  const open = ['unpaid', 'part_paid'].includes(i.status)
  const pending = i.transactions?.some(t => t.status === 'pending' && t.gateway === 'bank')

  return (
    <>
      <PageHeader title={`Invoice ${i.invoice_no}`} description={i.description} actions={<StatusBadge status={i.status} />} />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Card title="Charges"><InvoiceLines invoice={i} /></Card>
          <Card title="Payments"><MyTransactions rows={i.transactions ?? []} /></Card>
        </div>
        <div className="space-y-6">
          <Card title="Balance">
            <p className="text-2xl font-semibold">{naira(i.balance)}</p>
            <p className="text-sm text-muted">Paid {naira(i.amount_paid)} of {naira(i.total)}{i.due_on && <>, due {formatDate(i.due_on)}</>}</p>
            {open && i.minimum_payment !== undefined && i.minimum_payment < i.balance && <p className="mt-2 text-sm">Your next payment must be at least {naira(i.minimum_payment)}.</p>}
          </Card>
          {open && <PayCard invoice={i} pendingBank={!!pending} />}
        </div>
      </div>
    </>
  )
}

function MyTransactions({ rows }: { rows: Transaction[] }) {
  return (
    <DataTable rows={rows} rowKey={t => t.id} empty="No payments yet." columns={[
      { key: 'r', header: 'Reference', render: t => <span className="font-mono text-xs">{t.reference}</span> },
      { key: 'g', header: 'Method', render: t => GATEWAYS[t.gateway] ?? t.gateway },
      { key: 'a', header: 'Amount', render: t => naira(t.amount_received ?? t.amount) },
      { key: 's', header: 'Status', render: t => <><StatusBadge status={t.status} />{t.status === 'failed' && t.remarks && <span className="block text-xs text-bad">{t.remarks}</span>}</> },
      { key: 'rc', header: 'Receipt', render: t => (t.receipt ? <Link className="text-brand" to={`/receipts/${t.receipt.id}`}>{t.receipt.receipt_no}</Link> : t.status === 'pending' && t.gateway !== 'bank' ? <Link className="text-brand" to={`/payments/return?reference=${t.reference}`}>Check status</Link> : '—') },
    ]} />
  )
}

function PayCard({ invoice, pendingBank }: { invoice: Invoice; pendingBank: boolean }) {
  const online = invoice.gateways?.filter(g => g.online) ?? []
  const [amount, setAmount] = useState(String(invoice.minimum_payment ?? invoice.balance))
  const pay = useMutate<{ gateway: string; amount: number }, { data: { reference: string; authorization_url: string | null } }>('POST', `/my/invoices/${invoice.id}/pay`, [])
  const start = async (gateway: string) => {
    const res = await pay.mutateAsync({ gateway, amount: Number(amount) })
    if (res.data.authorization_url) window.location.assign(res.data.authorization_url)
  }
  return (
    <Card title="Pay">
      <TextField label="Amount to pay (₦)" type="number" min={invoice.minimum_payment ?? 1} max={invoice.balance} step="0.01" value={amount} onChange={e => setAmount(e.target.value)}
        error={pay.error instanceof ApiError ? pay.error.fieldError('amount') : undefined} />
      {online.length > 0 ? (
        <div className="mt-3 space-y-2">
          {online.map(g => <Button key={g.code} className="w-full" busy={pay.isPending && pay.variables?.gateway === g.code} onClick={() => start(g.code)}>Pay online with {g.name}</Button>)}
          <p className="text-xs text-muted">You will be sent to the gateway's secure page. Your invoice is updated once the gateway confirms payment to USIMS, not from the page you return to.</p>
        </div>
      ) : <p className="mt-3 text-sm text-muted">Online payment is not available for this institution yet.</p>}
      {pay.error && !(pay.error instanceof ApiError && pay.error.fieldError('amount')) && <div className="mt-2"><ErrorNotice error={pay.error} /></div>}
      {invoice.accepts_bank && <BankForm invoice={invoice} amount={amount} pendingBank={pendingBank} />}
    </Card>
  )
}

function BankForm({ invoice, amount, pendingBank }: { invoice: Invoice; amount: string; pendingBank: boolean }) {
  const instructions = useQuery({ queryKey: ['my-finance'], queryFn: () => api<{ data: MyFinance }>('/my/finance').then(r => r.data), select: d => d.bank_instructions })
  const [form, setForm] = useState({ reference: '', paid_on: '' })
  const [file, setFile] = useState<File | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const [done, setDone] = useState(false)
  const q = useQuery({ queryKey: ['my-invoice', invoice.id], enabled: false, queryFn: () => api<{ data: Invoice }>(`/my/invoices/${invoice.id}`).then(r => r.data) })
  if (pendingBank && !done) return <p className="mt-4 border-t border-line pt-4 text-sm text-muted">A bank payment you recorded is waiting for Bursary to verify it.</p>
  if (done) return <p className="mt-4 border-t border-line pt-4 text-sm">Thank you. Bursary will check your payment against the bank statement and you will be notified.</p>
  return (
    <form className="mt-4 space-y-3 border-t border-line pt-4" onSubmit={async e => {
      e.preventDefault(); if (!file) return
      setBusy(true); setError(null)
      try {
        const f = new FormData(); f.append('amount', amount); f.append('reference', form.reference); f.append('paid_on', form.paid_on); f.append('file', file)
        await upload(`/my/invoices/${invoice.id}/bank-payments`, f); setDone(true); await q.refetch()
      } catch (err) { setError(err) } finally { setBusy(false) }
    }}>
      <p className="text-sm font-medium">Paid at the bank?</p>
      {instructions.data && <p className="whitespace-pre-line text-xs text-muted">{instructions.data}</p>}
      <TextField label="Teller or transfer reference" required value={form.reference} onChange={e => setForm({ ...form, reference: e.target.value })} />
      <TextField label="Date paid" type="date" required value={form.paid_on} onChange={e => setForm({ ...form, paid_on: e.target.value })} />
      <div><label htmlFor="teller" className="mb-1 block text-sm font-medium">Teller or receipt (PDF, JPG, PNG)</label><input id="teller" type="file" required accept=".pdf,.jpg,.jpeg,.png" className="text-sm" onChange={e => setFile(e.target.files?.[0] ?? null)} /></div>
      <ErrorNotice error={error} />
      <Button type="submit" variant="secondary" busy={busy}>Record bank payment of {naira(Number(amount))}</Button>
    </form>
  )
}

/** Where the gateway sends the payer back. USIMS asks the gateway itself before showing the outcome. */
export function PaymentReturnPage() {
  const [params] = useSearchParams()
  const reference = params.get('reference') ?? params.get('trxref') ?? params.get('orderID') ?? params.get('orderId')
  const invoice = params.get('invoice')
  const confirm = useQuery({
    queryKey: ['payment-return', reference], enabled: !!reference, retry: false,
    queryFn: () => api<{ data: Transaction & { invoice_id: string } }>(`/my/payments/${encodeURIComponent(reference!)}/confirm`, { method: 'POST' }).then(r => r.data),
  })
  const t = confirm.data
  const back = t?.invoice_id ?? invoice
  return (
    <>
      <PageHeader title="Payment status" />
      <Card>
        {!reference && <p className="text-sm">No payment reference was returned by the gateway. {back && <Link className="text-brand" to={`/fees/invoices/${back}`}>Back to the invoice</Link>}</p>}
        {confirm.isLoading && <p className="flex items-center gap-2 text-sm"><Spinner small /> Confirming your payment with the gateway…</p>}
        <ErrorNotice error={confirm.error} />
        {t && (
          <div className="space-y-2 text-sm">
            <p>Reference <span className="font-mono">{t.reference}</span>: <StatusBadge status={t.status} /></p>
            {t.status === 'successful' && <p>Your payment of {naira(t.amount_received ?? t.amount)} is confirmed. {t.receipt && <Link className="text-brand" to={`/receipts/${t.receipt.id}`}>View receipt {t.receipt.receipt_no}</Link>}</p>}
            {t.status === 'pending' && <p>The gateway has not confirmed this payment yet. If you completed it, it will appear on your invoice once the gateway notifies USIMS. You can <button className="text-brand" onClick={() => confirm.refetch()}>check again</button>.</p>}
            {t.status === 'failed' && <p>The gateway reported this payment as not completed. No money was recorded against your invoice.</p>}
            {back && <p><Link className="text-brand" to={`/fees/invoices/${back}`}>Back to the invoice</Link></p>}
          </div>
        )}
      </Card>
    </>
  )
}
