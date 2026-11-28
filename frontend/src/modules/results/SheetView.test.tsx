import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { SheetView } from './SheetView'
import type { ResultSheet } from './types'

const sheet = (overrides: Partial<ResultSheet> = {}): ResultSheet => ({
  id: 's1', status: 'draft',
  offering: { id: 'o1', code: 'CSC 101', title: 'Introduction to Computing', units: 3, group: 'A', department: 'Computer Science', session: '2026/2027', semester: 'First semester' },
  scheme: { name: 'CA 30, exam 70', components: [{ code: 'TEST', name: 'Test', max: 20 }, { code: 'ASSIGNMENT', name: 'Assignment', max: 10 }, { code: 'EXAM', name: 'Examination', max: 70 }] },
  scale: { name: 'Five point', bands: [{ grade: 'A', min_score: 70, max_score: 100, point: 5, passed: true }, { grade: 'C', min_score: 50, max_score: 69, point: 3, passed: true }, { grade: 'F', min_score: 0, max_score: 49, point: 0, passed: false }] },
  entries: [
    { student_id: 'st1', matric_no: '2026/0001', name: 'Obi, Ada', scores: {}, remark: null, total: null, grade: null, point: null, passed: null },
    { student_id: 'st2', matric_no: '2026/0002', name: 'Bello, Tunde', scores: { TEST: 10, ASSIGNMENT: 5, EXAM: 40 }, remark: null, total: 55, grade: 'C', point: 3, passed: true },
  ],
  distribution: { C: 1 }, submitted: null, approved_at: null, published_at: null, workflow: null,
  can: { enter: true, publish: false },
  ...overrides,
})

function show(s: ResultSheet) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  render(<QueryClientProvider client={client}><MemoryRouter><SheetView sheet={s} queryKey={['x']} /></MemoryRouter></QueryClientProvider>)
}

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

describe('result sheet', () => {
  it('grades scores as the lecturer types and flags a score over the maximum', () => {
    show(sheet())
    const row = screen.getByText('2026/0001').closest('tr')!
    fireEvent.change(screen.getByLabelText('Test for 2026/0001'), { target: { value: '18' } })
    fireEvent.change(screen.getByLabelText('Assignment for 2026/0001'), { target: { value: '8' } })
    expect(within(row).getAllByText('–').length).toBeGreaterThan(0) // incomplete: no grade yet
    fireEvent.change(screen.getByLabelText('Examination for 2026/0001'), { target: { value: '52' } })
    expect(within(row).getByText('78')).toBeInTheDocument()
    expect(within(row).getByText('A')).toBeInTheDocument()
    fireEvent.change(screen.getByLabelText('Test for 2026/0001'), { target: { value: '25' } })
    expect(within(row).getByText('Test is out of 20')).toBeInTheDocument()
  })

  it('grades an absent student on what was scored and saves through the API', async () => {
    const fetch = vi.fn(async () => new Response(JSON.stringify({ data: sheet() }), { status: 200, headers: { 'Content-Type': 'application/json' } }))
    vi.stubGlobal('fetch', fetch)
    show(sheet())
    const row = screen.getByText('2026/0001').closest('tr')!
    fireEvent.change(screen.getByLabelText('Remark for 2026/0001'), { target: { value: 'absent' } })
    expect(within(row).getByText('F')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    expect(await screen.findByText('Saved.')).toBeInTheDocument()
    const calls = fetch.mock.calls as unknown as [string, RequestInit][]
    const put = calls.find(([, init]) => init?.method === 'PUT')!
    expect(put[0]).toContain('/offerings/o1/results')
    expect(JSON.parse(String(put[1].body)).rows[0]).toEqual({ student_id: 'st1', remark: 'absent', scores: {} })
  })

  it('is read-only for reviewers and offers publishing once approved', () => {
    show(sheet({ status: 'approved', can: { enter: false, publish: true } }))
    expect(screen.queryByLabelText('Test for 2026/0001')).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Publish to students' })).toBeInTheDocument()
  })
})
