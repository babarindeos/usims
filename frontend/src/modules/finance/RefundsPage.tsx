import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, formatDate, PageHeader, SelectField, StatusBadge } from '../../design-system'
import { api } from '../../lib/api'
import { useMutate } from '../../lib/useMutate'
import { askReason } from '../academic/shared'
import { naira } from './shared'
import { GATEWAYS, type RefundRow } from './types'

/** Refunds are requested on a payment, approved by the Bursar, then recorded here once the money is sent back. */
export function RefundsPage() {
  const { can } = useAuth()
  const [status, setStatus] = useState('')
  const rows = useQuery({ queryKey: ['refunds', status], queryFn: () => api<{ data: RefundRow[] }>(`/refunds?status=${status}`).then(r => r.data) })
  const process = useMutate<{ id: string; reference: string }>('POST', b => `/refunds/${b.id}/process`, [['refunds']])
  return (
    <>
      <PageHeader title="Refunds" description="Approved refunds are paid out outside USIMS (bank transfer or the gateway's refund screen). Record the transfer reference here to close them." />
      <Card>
        <SelectField label="Status" value={status} onChange={e => setStatus(e.target.value)} className="mb-3 max-w-xs">
          <option value="">Any</option>{['in_review', 'returned', 'approved', 'rejected', 'processed'].map(s => <option key={s} value={s}>{s.replace('_', ' ')}</option>)}
        </SelectField>
        <ErrorNotice error={process.error} />
        <DataTable rows={rows.data} loading={rows.isLoading} rowKey={r => r.id} empty="No refunds." columns={[
          { key: 'p', header: 'Payer', render: r => <>{r.payer}<span className="block text-xs text-muted">{r.invoice_no}</span></> },
          { key: 'pay', header: 'Payment', render: r => <Link className="font-mono text-xs text-brand" to={`/finance/payments/${r.payment.id}`}>{r.payment.reference}</Link> },
          { key: 'g', header: 'Method', render: r => GATEWAYS[r.payment.gateway] ?? r.payment.gateway },
          { key: 'a', header: 'Refund', render: r => naira(r.amount), className: 'tabular-nums' },
          { key: 'r', header: 'Reason', render: r => <>{r.reason}<span className="block text-xs text-muted">{r.requested_by} · {formatDate(r.created_at)}</span></> },
          { key: 's', header: 'Status', render: r => <><StatusBadge status={r.status} />{r.processed_reference && <span className="block font-mono text-xs text-muted">{r.processed_reference}</span>}</> },
          { key: 'x', header: '', render: r => r.status === 'approved' && can('refunds.process') && (
            <Button variant="secondary" onClick={() => { const ref = askReason('Transfer or gateway refund reference:'); if (ref) process.mutate({ id: r.id, reference: ref }) }}>Record payout</Button>
          ) },
        ]} />
      </Card>
    </>
  )
}
