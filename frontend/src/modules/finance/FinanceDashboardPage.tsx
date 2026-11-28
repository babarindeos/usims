import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Card, ErrorNotice, PageHeader, SelectField, Spinner, Stat } from '../../design-system'
import { api } from '../../lib/api'
import { useSessions } from '../academic/shared'
import { naira, useGateways } from './shared'
import { Bars } from './ui'
import { GATEWAYS, PURPOSES, type Breakdown, type Dashboard } from './types'

const rows = (b: Breakdown[], names: Record<string, string> = {}) => b.map(r => ({ label: names[r.label] ?? r.label, amount: Number(r.amount) }))

/** Bursary overview computed from recorded invoices and verified payments. Collections are net of refunds. */
export function FinanceDashboardPage() {
  const sessions = useSessions()
  const [session, setSession] = useState('')
  const q = useQuery({ queryKey: ['finance-dashboard', session], queryFn: () => api<{ data: Dashboard }>(`/finance/dashboard${session ? `?session=${session}` : ''}`).then(r => r.data) })
  const gateways = useGateways()
  const d = q.data
  const offline = gateways.data?.filter(g => g.online && (!g.enabled || !g.configured)) ?? []

  return (
    <>
      <PageHeader title="Bursary dashboard" description="Figures come straight from invoices and verified payments." actions={
        <SelectField label="Session" value={session} onChange={e => setSession(e.target.value)}>
          <option value="">All sessions</option>{sessions.data?.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
        </SelectField>} />
      {offline.length > 0 && (
        <p className="mb-4 rounded-md border border-warn/30 bg-warn/5 px-3 py-2 text-sm">
          {offline.map(g => `${g.name} is ${g.configured ? 'not enabled' : 'not configured'}`).join('; ')}. Payers can only use the methods that are on. <Link className="text-brand" to="/finance/config">Payment gateways</Link>
        </p>
      )}
      <ErrorNotice error={q.error} />
      {!d ? <Spinner /> : (
        <>
          <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Stat label="Invoiced" value={naira(d.invoices.amount)} hint={`${d.invoices.count} invoices (excluding cancelled)`} />
            <Stat label="Collected" value={naira(d.collections.amount)} hint={`${d.collections.count} verified payments, net of refunds`} />
            <Stat label="Outstanding" value={naira(d.outstanding.amount)} hint={`${d.outstanding.count} open invoices`} />
            <Stat label="Awaiting confirmation" value={naira(d.pending.amount)} hint={`${d.pending.count} pending · ${d.failed.count} failed · ${d.refunds.count} refunded (${naira(d.refunds.amount)})`} />
          </div>
          <div className="grid gap-6 lg:grid-cols-2">
            <Card title="Collections by purpose"><Bars rows={rows(d.by_purpose, PURPOSES)} empty="No collections yet." /></Card>
            <Card title="Collections by method"><Bars rows={rows(d.by_gateway, GATEWAYS)} empty="No collections yet." /></Card>
            <Card title="Collections by faculty"><Bars rows={rows(d.by_faculty)} empty="No student collections yet." /></Card>
            <Card title="Collections by programme"><Bars rows={rows(d.by_programme)} empty="No student collections yet." /></Card>
            <Card title="Collections by session"><Bars rows={rows(d.by_session)} empty="No collections yet." /></Card>
            <Card title="Invoiced by fee category"><Bars rows={d.by_category.map(c => ({ label: c.label, amount: Number(c.invoiced) }))} empty="Nothing invoiced yet." /></Card>
          </div>
        </>
      )}
    </>
  )
}
