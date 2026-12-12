import { useQuery } from '@tanstack/react-query'
import { api, qs } from '../../lib/api'
import type { Overview } from './ReportingPages'

export function useOverview(enabled: boolean, session = '') {
  return useQuery({ queryKey: ['overview', session], enabled, queryFn: () => api<{ data: Overview }>(`/dashboard/overview${qs({ session })}`).then(r => r.data) })
}
