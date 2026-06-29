import { create } from 'zustand'
import { toast } from 'sonner'
import type { Distributor, DistributorInput } from '@core/types/distributor'
import { distributorsApi, type ListDistributorsParams } from '@service/api/distributors'

interface DistributorsState {
  // Data
  items: Distributor[]
  total: number
  page: number
  perPage: number
  totalPages: number

  // Loading states
  isLoading: boolean
  /** True once the first list fetch has settled (success or error). */
  hasLoaded: boolean
  isSubmitting: boolean
  error: string | null

  // Current item for edit/view
  current: Distributor | null

  // Actions
  fetchList: (params?: ListDistributorsParams) => Promise<void>
  fetchOne: (id: number) => Promise<void>
  create: (input: DistributorInput) => Promise<Distributor>
  update: (id: number, input: DistributorInput) => Promise<Distributor>
  delete: (id: number) => Promise<void>
  bulkActivate: (ids: number[]) => Promise<void>
  bulkDeactivate: (ids: number[]) => Promise<void>
  bulkDelete: (ids: number[]) => Promise<void>
  bulkPermanentDelete: (ids: number[]) => Promise<void>
  bulkRestore: (ids: number[]) => Promise<void>
  clearCurrent: () => void
  clearError: () => void
}

export const useDistributorsStore = create<DistributorsState>((set, get) => ({
  // Initial state
  items: [],
  total: 0,
  page: 1,
  perPage: 10,
  totalPages: 0,
  isLoading: false,
  hasLoaded: false,
  isSubmitting: false,
  error: null,
  current: null,

  fetchList: async (params) => {
    set({ isLoading: true, error: null })
    try {
      const response = await distributorsApi.list(params)
      set({
        items: response.items,
        total: response.total,
        page: response.page,
        perPage: response.perPage,
        totalPages: response.totalPages,
        isLoading: false,
        hasLoaded: true,
      })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch distributors',
        isLoading: false,
        hasLoaded: true,
      })
    }
  },

  fetchOne: async (id) => {
    set({ isLoading: true, error: null, current: null })
    try {
      const distributor = await distributorsApi.get(id)
      set({ current: distributor, isLoading: false })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch distributor',
        isLoading: false,
      })
    }
  },

  create: async (input) => {
    set({ isSubmitting: true, error: null })
    try {
      const distributor = await distributorsApi.create(input)
      set({ isSubmitting: false })
      toast.success('Distributor created successfully')
      get().fetchList({ page: get().page, perPage: get().perPage })
      return distributor
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to create distributor'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  update: async (id, input) => {
    set({ isSubmitting: true, error: null })
    try {
      const distributor = await distributorsApi.update(id, input)
      set({ current: distributor, isSubmitting: false })
      toast.success('Distributor updated successfully')
      get().fetchList({ page: get().page, perPage: get().perPage })
      return distributor
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update distributor'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  delete: async (id) => {
    set({ isSubmitting: true, error: null })
    try {
      await distributorsApi.delete(id)
      set({ isSubmitting: false })
      toast.success('Distributor moved to Trash')
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete distributor'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkActivate: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await distributorsApi.bulk('activate', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} distributor(s) activated`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to activate distributors'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkDeactivate: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await distributorsApi.bulk('deactivate', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} distributor(s) deactivated`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to deactivate distributors'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await distributorsApi.bulk('delete', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} distributor(s) moved to Trash`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete distributors'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkPermanentDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      const result = await distributorsApi.bulk('permanent_delete', ids)
      set({ isSubmitting: false })
      toast.success(`${result.affected} distributor(s) permanently deleted`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to permanently delete distributors'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkRestore: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await distributorsApi.bulk('restore', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} distributor(s) restored`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to restore distributors'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  clearCurrent: () => set({ current: null }),
  clearError: () => set({ error: null }),
}))
