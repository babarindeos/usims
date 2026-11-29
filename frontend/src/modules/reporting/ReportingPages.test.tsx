import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { Checks } from '../graduation/GraduationPages'
import { CountBars, ReportPage } from './ReportingPages'

const json = (body: unknown) => Promise.resolve(new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } }))

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

describe('reports', () => {
  it('renders the columns the API returns and offers export only with permission', async () => {
    vi.stubGlobal('fetch', vi.fn((url: string) => {
      if (url.includes('/reports/students')) return json({ data: [{ matric_no: '2026/CSC/0001', name: 'Obi, Ada', status: 'active' }], columns: { matric_no: 'Matric no', name: 'Name', status: 'Status' }, meta: { current_page: 1, last_page: 1, total: 1 } })
      if (url.endsWith('/reports')) return json({ data: [{ key: 'students', title: 'Students', description: 'Student records', filters: ['q', 'level'], columns: {}, can_export: false }] })
      return json({ data: [] })
    }))
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
    render(<QueryClientProvider client={client}><MemoryRouter initialEntries={['/reports/students']}><Routes><Route path="/reports/:key" element={<ReportPage />} /></Routes></MemoryRouter></QueryClientProvider>)
    expect(await screen.findByText('Obi, Ada')).toBeTruthy()
    expect(screen.getByText('Matric no')).toBeTruthy()
    expect(screen.getByLabelText('Level')).toBeTruthy()
    expect(screen.queryByLabelText('Programme')).toBeNull()
    expect(screen.queryByText('Export CSV')).toBeNull()
  })

  it('shows counts and an empty message', () => {
    render(<><CountBars rows={[{ label: 'active', count: 12 }]} /><CountBars rows={[]} empty="None yet." /></>)
    expect(screen.getByText('Active')).toBeTruthy()
    expect(screen.getByText('12')).toBeTruthy()
    expect(screen.getByText('None yet.')).toBeTruthy()
  })

  it('marks graduation checks as met or not met', () => {
    render(<Checks checks={[{ check: 'Minimum CGPA', passed: true, detail: '3.20 against 1.00' }, { check: 'Fees cleared', passed: false, detail: '₦5,000 unpaid' }]} />)
    expect(screen.getByText('(met)', { exact: false })).toBeTruthy()
    expect(screen.getByText('(not met)', { exact: false })).toBeTruthy()
  })
})
