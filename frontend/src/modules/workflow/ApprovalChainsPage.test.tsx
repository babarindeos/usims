import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApprovalChainsPage } from './ApprovalChainsPage'

const json = (body: unknown) => Promise.resolve(new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } }))

afterEach(() => { cleanup(); vi.unstubAllGlobals() })

describe('approval chains', () => {
  it('says who decides and who an overdue stage escalates to, and edits a copy as a new version', async () => {
    vi.stubGlobal('fetch', vi.fn(() => json({
      data: [{ id: 4, process: 'result_sheet', code: 'results.default', name: 'Result sheet approval', version: 1, conditions: null, priority: 0, allow_self_approval: false, status: 'active', stages: [
        { id: 9, code: 'hod', name: 'HOD review', permission_code: 'results.approve_department', due_in_hours: 72, can_return: true, escalate_after_hours: 48, escalation_permission_code: 'results.approve_college' },
      ] }],
      meta: { permissions: [
        { code: 'results.approve_department', module: 'results', description: 'Approve department results', roles: ['Head of Department'] },
        { code: 'results.approve_college', module: 'results', description: 'Approve college results', roles: ['Dean'] },
      ] },
    })))
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
    render(<QueryClientProvider client={client}><ApprovalChainsPage /></QueryClientProvider>)
    expect(await screen.findByText('Result sheet approval · version 1')).toBeTruthy()
    expect(screen.getByText('Head of Department')).toBeTruthy()
    expect(screen.getByText('3 days')).toBeTruthy()
    expect(screen.getByText('Dean')).toBeTruthy()

    fireEvent.click(screen.getByText('Change'))
    expect((screen.getByLabelText('Code of the new version') as HTMLInputElement).value).toBe('results.default.v2')
    expect((screen.getByLabelText('Escalate after overdue by (hours)') as HTMLInputElement).value).toBe('48')
    expect(screen.getByText('Save as version 2')).toBeTruthy()
  })
})
