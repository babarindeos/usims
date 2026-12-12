import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import type { FeeCategory, FeeItem, Gateway } from './types'

export const naira = (n: number | string | null | undefined) =>
  new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 2 }).format(Number(n ?? 0))

export function useFeeItems(includeInactive = false) {
  return useQuery({ queryKey: ['fee-items', includeInactive], queryFn: () => api<{ data: FeeItem[] }>(`/fee-items${includeInactive ? '?include_inactive=1' : ''}`).then(r => r.data), staleTime: 60_000 })
}

export function useFeeCategories(includeInactive = false) {
  return useQuery({ queryKey: ['fee-categories', includeInactive], queryFn: () => api<{ data: FeeCategory[] }>(`/fee-categories${includeInactive ? '?include_inactive=1' : ''}`).then(r => r.data), staleTime: 60_000 })
}

export function useGateways() {
  return useQuery({ queryKey: ['payment-gateways'], queryFn: () => api<{ data: Gateway[] }>('/payment-gateways').then(r => r.data) })
}
