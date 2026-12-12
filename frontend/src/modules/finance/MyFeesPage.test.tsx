import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { MyInvoicePage, PaymentReturnPage } from './MyFeesPage'
import type { Invoice } from './types'

const invoice: Invoice = {
  id: 'inv1', invoice_no: 'INV-2026-000001', purpose: 'school_fees', description: 'School fees, 2026/2027',
  payer: { name: 'Obi, Ada', person_no: 'PER-1', email: null }, student: null, session: '2026/2027', currency: 'NGN',
  total: 50000, amount_paid: 0, balance: 50000, status: 'unpaid', due_on: null, issued_at: '2026-11-28T00:00:00Z', cancelled_at: null, cancel_reason: null,
  installments: [{ label: 'First', percent: 60 }, { label: 'Balance', percent: 40 }],
  lines: [{ id: 1, kind: 'charge', description: 'Tuition', amount: 50000, mandatory: true, category: 'Tuition', added_at: null }],
  transactions: [], minimum_payment: 30000, gateways: [{ code: 'bank', name: 'Bank', online: false }], accepts_bank: true,
}

function renderAt(path: string, route: string, element: React.ReactNode, respond: (url: string) => unknown) {
  const fetchMock = vi.fn(async (url: string) => new Response(JSON.stringify(respond(String(url))), { status: 200, headers: { 'Content-Type': 'application/json' } }))
  vi.stubGlobal('fetch', fetchMock)
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  render(<QueryClientProvider client={client}><MemoryRouter initialEntries={[path]}><Routes><Route path={route} element={element} /></Routes></MemoryRouter></QueryClientProvider>)
  return fetchMock
}

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

describe('fees portal', () => {
  it('says plainly when online payment is not available and shows the instalment minimum', async () => {
    renderAt('/fees/invoices/inv1', '/fees/invoices/:id', <MyInvoicePage />, url => (url.includes('/my/finance') ? { data: { bank_instructions: null } } : { data: invoice }))
    expect(await screen.findByText(/Online payment is not available/)).toBeInTheDocument()
    expect(screen.getByText(/at least ₦30,000/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Pay online/ })).not.toBeInTheDocument()
  })

  it('confirms the payment with the server instead of trusting the redirect', async () => {
    const fetchMock = renderAt('/payments/return?reference=PAY202600000001&invoice=inv1', '/payments/return', <PaymentReturnPage />, () => ({
      data: { reference: 'PAY202600000001', status: 'pending', amount: 50000, amount_received: null, receipt: null, invoice_id: 'inv1' },
    }))
    expect(await screen.findByText(/has not confirmed this payment yet/)).toBeInTheDocument()
    expect(fetchMock.mock.calls.some(([u]) => String(u).includes('/my/payments/PAY202600000001/confirm'))).toBe(true)
  })
})
