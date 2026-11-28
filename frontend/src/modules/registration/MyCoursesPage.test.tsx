import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { MyCoursesPage } from './MyCoursesPage'
import type { CatalogueRow, MyRegistration } from './types'

const row = (code: string, units: number, extra: Partial<CatalogueRow> = {}): CatalogueRow => ({
  course_id: [...code].reduce((h, c) => h * 31 + c.charCodeAt(0), 7), code, title: `${code} title`, units, level: 100, category: 'core', elective_group: null, corequisites: [],
  offering: { id: `off-${code}`, group: 'A', capacity: null, taken: 0 }, available: true, reason: null, compulsory: true, ...extra,
})

const view = (eligible: boolean): MyRegistration => ({
  student: { matric_no: '2026/CSC/0001', name: 'Obi, Ada', programme: 'B.Sc. Computer Science', level: 100, status: 'matriculated' },
  semester: { id: 7, name: 'First semester', session: '2026/2027', registration_opens_on: '2026-11-01', registration_closes_on: '2026-12-15', add_drop_opens_on: null, add_drop_closes_on: null },
  semesters: [{ id: 7, name: 'First semester' }],
  eligibility: [{ check: 'School fees', passed: eligible, detail: eligible ? 'Paid.' : 'First instalment not paid.' }],
  limits: { min: 4, max: 6 },
  catalogue: [row('CSC 101', 3), row('MTS 101', 3), row('CSC 103', 2, { category: 'elective', compulsory: false }), row('CSC 107', 2, { available: false, reason: 'Needs CSC 001 first.', compulsory: false, category: 'elective' })],
  registration: null,
})

function renderPage(data: MyRegistration) {
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ data }), { status: 200, headers: { 'Content-Type': 'application/json' } })))
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  render(<QueryClientProvider client={client}><MemoryRouter initialEntries={['/my-courses']}><Routes><Route path="/my-courses" element={<MyCoursesPage />} /></Routes></MemoryRouter></QueryClientProvider>)
}

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

describe('my courses', () => {
  it('preselects compulsory courses, blocks unmet prerequisites and flags overload', async () => {
    renderPage(view(true))
    const csc101 = await screen.findByRole('checkbox', { name: 'Register CSC 101' })
    expect(csc101).toBeChecked()
    expect(screen.getByRole('checkbox', { name: 'Register CSC 103' })).not.toBeChecked()
    expect(screen.getByRole('checkbox', { name: 'Register CSC 107' })).toBeDisabled()
    expect(screen.getByText('Needs CSC 001 first.')).toBeInTheDocument()
    expect(screen.getByText('6 of at most 6, at least 4')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('checkbox', { name: 'Register CSC 103' }))
    expect(screen.getByText('8 of at most 6, at least 4').closest('p')).toHaveClass('text-bad')
  })

  it('lets the student save but not submit while a check fails', async () => {
    renderPage(view(false))
    expect(await screen.findByText('First instalment not paid.')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Submit for approval' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Save selection' })).toBeEnabled()
  })
})
