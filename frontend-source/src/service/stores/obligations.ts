import { createRequestSequence } from './request-sequence'
import { create } from 'zustand'
import { toast } from 'sonner'
import type { Obligation, ObligationInput } from '@core/types/obligation'
import type { GenerateFulfillmentsResponse } from '@core/types/fulfillment'
import { obligationsApi, type ListObligationsParams } from '@service/api/obligations'

interface ObligationsState {
  // Data
  items: Obligation[]
  total: number
  page: number
  perPage: number
  totalPages: number

  // Loading states
  isLoading: boolean
  isSubmitting: boolean
  error: string | null

  // Current item for view
  current: Obligation | null

  // Last used list params for refresh after mutations
  lastListParams: ListObligationsParams | null

  // Actions
  fetchList: (params?: ListObligationsParams) => Promise<void>
  fetchOne: (id: number) => Promise<void>
  update: (id: number, input: ObligationInput) => Promise<Obligation>
  bulkApprove: (ids: number[]) => Promise<void>
  bulkReject: (ids: number[]) => Promise<void>
  bulkMarkPending: (ids: number[]) => Promise<void>
  bulkDelete: (ids: number[]) => Promise<void>
  bulkPermanentDelete: (ids: number[]) => Promise<void>
  bulkRestore: (ids: number[]) => Promise<void>
  generateFulfillments: (ids: number[]) => Promise<GenerateFulfillmentsResponse>
  clearCurrent: () => void
  clearError: () => void
}

/** Orders this store's list requests, so a slow answer cannot overwrite a newer one. */
const listRequests = createRequestSequence()

export const useObligationsStore = create<ObligationsState>((set, get) => ({
  // Initial state
  items: [],
  total: 0,
  page: 1,
  perPage: 10,
  totalPages: 0,
  isLoading: false,
  isSubmitting: false,
  error: null,
  current: null,
  lastListParams: null,

  fetchList: async (params) => {
    const request = listRequests.begin()
    set({ isLoading: true, error: null, lastListParams: params || null })
    try {
      const response = await obligationsApi.list(params)
      // A newer list request went out while this one was in flight. Its answer is the one to show.
      if (!listRequests.isCurrent(request)) return
      set({
        items: response.items,
        total: response.total,
        page: response.page,
        perPage: response.perPage,
        totalPages: response.totalPages,
        isLoading: false,
      })
    } catch (err) {
      if (!listRequests.isCurrent(request)) return
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch obligations',
        isLoading: false,
      })
    }
  },

  fetchOne: async (id) => {
    set({ isLoading: true, error: null, current: null })
    try {
      const obligation = await obligationsApi.get(id)
      set({ current: obligation, isLoading: false })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch obligation',
        isLoading: false,
      })
    }
  },

  update: async (id, input) => {
    set({ isSubmitting: true, error: null })
    try {
      const obligation = await obligationsApi.update(id, input)
      set({ current: obligation, isSubmitting: false })
      toast.success('Obligation updated successfully')
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
      return obligation
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update obligation'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkApprove: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await obligationsApi.bulk('approve', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} obligation(s) approved`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to approve obligations'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkReject: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await obligationsApi.bulk('reject', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} obligation(s) rejected`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to reject obligations'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkMarkPending: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await obligationsApi.bulk('markPending', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} obligation(s) marked as pending`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update obligations'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await obligationsApi.bulk('delete', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} obligation(s) moved to Trash`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete obligations'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkPermanentDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      const result = await obligationsApi.bulk('permanent_delete', ids)
      set({ isSubmitting: false })
      toast.success(`${result.affected} obligation(s) permanently deleted`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to permanently delete obligations'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkRestore: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await obligationsApi.bulk('markPending', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} obligation(s) restored`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to restore obligations'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  generateFulfillments: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      const result = await obligationsApi.generateFulfillments(ids)
      set({ isSubmitting: false })
      const count = result.fulfillments.length
      toast.success(`${count} fulfillment${count !== 1 ? 's' : ''} created`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
      return result
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to generate fulfillments'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  clearCurrent: () => set({ current: null }),
  clearError: () => set({ error: null }),
}))
