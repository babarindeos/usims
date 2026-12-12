import { useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Button, ErrorNotice, formatDate, Spinner } from '../../design-system'
import { api } from '../../lib/api'
import { naira } from './shared'
import { GATEWAYS } from './types'

type ReceiptData = {
  id: string; receipt_no: string; issued_at: string; amount: number; payer: string; person_no: string; matric_no: string | null; programme: string | null
  invoice: { invoice_no: string; description: string; session: string | null; total: number; balance: number }
  payment: { reference: string; gateway: string; gateway_reference: string | null; paid_at: string | null }
  institution: string | null
}

/** Printable official receipt, issued only for a verified payment. */
export function ReceiptPage() {
  const { id } = useParams()
  const q = useQuery({ queryKey: ['receipt', id], queryFn: () => api<{ data: ReceiptData }>(`/receipts/${id}`).then(r => r.data) })
  const r = q.data
  if (!r) return q.error ? <ErrorNotice error={q.error} /> : <Spinner />
  const row = (label: string, value: React.ReactNode) => <div className="flex justify-between gap-4 border-b border-line py-1.5 text-sm"><span className="text-muted">{label}</span><span className="text-right">{value}</span></div>
  return (
    <div className="mx-auto max-w-xl">
      <div className="mb-4 flex justify-end print:hidden"><Button variant="secondary" onClick={() => window.print()}>Print</Button></div>
      <div className="rounded-lg border border-line bg-surface p-6">
        <p className="text-center text-lg font-semibold">{r.institution ?? 'Official receipt'}</p>
        <p className="mb-4 text-center text-sm text-muted">Payment receipt</p>
        {row('Receipt number', <span className="font-mono">{r.receipt_no}</span>)}
        {row('Issued', formatDate(r.issued_at, true))}
        {row('Received from', `${r.payer} (${r.matric_no ?? r.person_no})`)}
        {r.programme && row('Programme', r.programme)}
        {row('For', `${r.invoice.description} (invoice ${r.invoice.invoice_no})`)}
        {row('Method', `${GATEWAYS[r.payment.gateway] ?? r.payment.gateway}${r.payment.gateway_reference ? `, ref ${r.payment.gateway_reference}` : ''}`)}
        {row('Payment reference', <span className="font-mono">{r.payment.reference}</span>)}
        {row('Paid', formatDate(r.payment.paid_at, true))}
        <div className="mt-3 flex justify-between text-base font-semibold"><span>Amount received</span><span>{naira(r.amount)}</span></div>
        <p className="mt-1 text-right text-sm text-muted">Invoice balance after this payment: {naira(r.invoice.balance)}</p>
      </div>
    </div>
  )
}
