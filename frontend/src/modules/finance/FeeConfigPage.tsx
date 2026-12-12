import { useState, type FormEvent } from 'react'
import { useAuth } from '../../app/auth'
import { Button, Card, DataTable, ErrorNotice, PageHeader, SelectField, StatusBadge, TextField } from '../../design-system'
import { ApiError } from '../../lib/api'
import { useMutate } from '../../lib/useMutate'
import { useFeeCategories, useFeeItems, useGateways } from './shared'

/** Fee categories and items (the building blocks of schedules) and which payment methods payers may use. */
export function FeeConfigPage() {
  const { can } = useAuth()
  const edit = can('fees.configure')
  const categories = useFeeCategories(true)
  const items = useFeeItems(true)
  const cat = useMutate<Record<string, unknown>>('POST', '/fee-categories', [['fee-categories']])
  const catToggle = useMutate<{ id: number; active: boolean }>('PATCH', b => `/fee-categories/${b.id}`, [['fee-categories']])
  const item = useMutate<Record<string, unknown>>('POST', '/fee-items', [['fee-items']])
  const itemToggle = useMutate<{ id: number; active: boolean }>('PATCH', b => `/fee-items/${b.id}`, [['fee-items']])
  const [c, setC] = useState({ code: '', name: '' })
  const [i, setI] = useState({ code: '', name: '', category: '', description: '' })
  const catErr = cat.error instanceof ApiError ? cat.error : null
  const itemErr = item.error instanceof ApiError ? item.error : null

  const addCategory = async (e: FormEvent) => { e.preventDefault(); await cat.mutateAsync({ ...c, code: c.code.toUpperCase() }); setC({ code: '', name: '' }) }
  const addItem = async (e: FormEvent) => { e.preventDefault(); await item.mutateAsync({ ...i, code: i.code.toUpperCase(), description: i.description || null }); setI({ code: '', name: '', category: '', description: '' }) }

  return (
    <>
      <PageHeader title="Fee items and gateways" description="Items are named once and priced per schedule. Deactivated items stay on old invoices but cannot be added to new schedules." />
      <GatewaysCard />
      <div className="mt-6 grid gap-6 lg:grid-cols-2">
        <Card title="Fee items">
          <DataTable rows={items.data} loading={items.isLoading} rowKey={r => r.id} columns={[
            { key: 'n', header: 'Item', render: r => <>{r.name}<span className="block font-mono text-xs text-muted">{r.code}</span></> },
            { key: 'c', header: 'Category', render: r => r.category?.name },
            { key: 's', header: '', render: r => (edit ? <Button variant="ghost" onClick={() => itemToggle.mutate({ id: r.id, active: !r.active })}>{r.active ? 'Deactivate' : 'Activate'}</Button> : <StatusBadge status={r.active ? 'active' : 'inactive'} />) },
          ]} />
          {edit && (
            <form onSubmit={addItem} className="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-2">
              <TextField label="Code" required placeholder="SPORTS" value={i.code} onChange={e => setI({ ...i, code: e.target.value })} error={itemErr?.fieldError('code')} />
              <TextField label="Name" required value={i.name} onChange={e => setI({ ...i, name: e.target.value })} error={itemErr?.fieldError('name')} />
              <SelectField label="Category" required value={i.category} onChange={e => setI({ ...i, category: e.target.value })}>
                <option value="">Choose…</option>{categories.data?.filter(x => x.active).map(x => <option key={x.code} value={x.code}>{x.name}</option>)}
              </SelectField>
              <TextField label="Description" value={i.description} onChange={e => setI({ ...i, description: e.target.value })} />
              <div className="sm:col-span-2"><Button type="submit" variant="secondary" busy={item.isPending}>Add item</Button></div>
            </form>
          )}
          <ErrorNotice error={itemToggle.error} />
        </Card>
        <Card title="Fee categories">
          <DataTable rows={categories.data} loading={categories.isLoading} rowKey={r => r.id} columns={[
            { key: 'n', header: 'Category', render: r => <>{r.name}<span className="block font-mono text-xs text-muted">{r.code}</span></> },
            { key: 's', header: '', render: r => (edit ? <Button variant="ghost" onClick={() => catToggle.mutate({ id: r.id, active: !r.active })}>{r.active ? 'Deactivate' : 'Activate'}</Button> : <StatusBadge status={r.active ? 'active' : 'inactive'} />) },
          ]} />
          {edit && (
            <form onSubmit={addCategory} className="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-3">
              <TextField label="Code" required value={c.code} onChange={e => setC({ ...c, code: e.target.value })} error={catErr?.fieldError('code')} />
              <TextField label="Name" required value={c.name} onChange={e => setC({ ...c, name: e.target.value })} error={catErr?.fieldError('name')} />
              <div className="flex items-end"><Button type="submit" variant="secondary" busy={cat.isPending}>Add</Button></div>
            </form>
          )}
        </Card>
      </div>
    </>
  )
}

function GatewaysCard() {
  const { can } = useAuth()
  const gateways = useGateways()
  const toggle = useMutate<{ code: string; enabled: boolean }>('PATCH', b => `/payment-gateways/${b.code}`, [['payment-gateways']])
  return (
    <Card title="Payment methods">
      <p className="mb-3 text-sm text-muted">Gateway merchant keys are kept in the server environment, never in the database. A gateway can be enabled only once its keys are present. Give each gateway its webhook URL in the merchant dashboard.</p>
      <ErrorNotice error={toggle.error} />
      <DataTable rows={gateways.data} loading={gateways.isLoading} rowKey={g => g.code} columns={[
        { key: 'n', header: 'Method', render: g => g.name },
        { key: 'c', header: 'Set up', render: g => (g.online ? (g.configured ? 'Keys present' : <span className="text-bad">No keys on the server</span>) : 'Manual verification') },
        { key: 'w', header: 'Webhook URL', render: g => (g.webhook_url ? <code className="break-all text-xs">{g.webhook_url}</code> : '—') },
        { key: 'u', header: 'Unreconciled', render: g => g.unreconciled },
        { key: 's', header: 'Status', render: g => <StatusBadge status={g.enabled ? 'active' : 'inactive'} /> },
        { key: 'x', header: '', render: g => can('gateways.manage') && <Button variant="ghost" busy={toggle.isPending && toggle.variables?.code === g.code} onClick={() => toggle.mutate({ code: g.code, enabled: !g.enabled })}>{g.enabled ? 'Disable' : 'Enable'}</Button> },
      ]} />
    </Card>
  )
}
