import { createRequestSequence } from './request-sequence'
import { create } from 'zustand'
import { toast } from 'sonner'
import type { Program, ProgramInput } from '@core/types/program'
import { programsApi, type ListProgramsParams } from '@service/api/programs'

interface ProgramsState {
  // Data
  items: Program[]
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
  current: Program | null

  // Last used list params for refresh after mutations
  lastListParams: ListProgramsParams | null

  // Actions
  fetchList: (params?: ListProgramsParams) => Promise<void>
  fetchOne: (id: number) => Promise<void>
  create: (input: ProgramInput) => Promise<Program>
  update: (id: number, input: ProgramInput) => Promise<Program>
  delete: (id: number) => Promise<void>
  bulkActivate: (ids: number[]) => Promise<void>
  bulkDeactivate: (ids: number[]) => Promise<void>
  bulkDelete: (ids: number[]) => Promise<void>
  bulkPermanentDelete: (ids: number[]) => Promise<void>
  bulkRestore: (ids: number[]) => Promise<void>
  clearCurrent: () => void
  clearError: () => void
}

/** Orders this store's list requests, so a slow answer cannot overwrite a newer one. */
const listRequests = createRequestSequence()

export const useProgramsStore = create<ProgramsState>((set, get) => ({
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
  lastListParams: null,

  fetchList: async (params) => {
    const request = listRequests.begin()
    set({ isLoading: true, error: null, lastListParams: params || null })
    try {
      const response = await programsApi.list(params)
      // A newer list request went out while this one was in flight. Its answer is the one to show.
      if (!listRequests.isCurrent(request)) return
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
      if (!listRequests.isCurrent(request)) return
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch programs',
        isLoading: false,
        hasLoaded: true,
      })
    }
  },

  fetchOne: async (id) => {
    set({ isLoading: true, error: null, current: null })
    try {
      const program = await programsApi.get(id)
      set({ current: program, isLoading: false })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch program',
        isLoading: false,
      })
    }
  },

  create: async (input) => {
    set({ isSubmitting: true, error: null })
    try {
      const program = await programsApi.create(input)
      set({ isSubmitting: false })
      toast.success('Program created successfully')
      // Refresh the list
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
      return program
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to create program'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  update: async (id, input) => {
    set({ isSubmitting: true, error: null })
    try {
      const program = await programsApi.update(id, input)
      set({ current: program, isSubmitting: false })
      toast.success('Program updated successfully')
      // Refresh the list
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
      return program
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update program'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  delete: async (id) => {
    set({ isSubmitting: true, error: null })
    try {
      await programsApi.delete(id)
      set({ isSubmitting: false })
      toast.success('Program moved to Trash')
      // Refresh the list
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete program'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  clearCurrent: () => set({ current: null }),

  clearError: () => set({ error: null }),

  bulkActivate: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await programsApi.bulk('activate', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} program(s) activated`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to activate programs'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkDeactivate: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await programsApi.bulk('deactivate', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} program(s) deactivated`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to deactivate programs'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await programsApi.bulk('delete', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} program(s) moved to Trash`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete programs'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkPermanentDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      const result = await programsApi.bulk('permanent_delete', ids)
      set({ isSubmitting: false })
      toast.success(`${result.affected} program(s) permanently deleted`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to permanently delete programs'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkRestore: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await programsApi.bulk('restore', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} program(s) restored`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to restore programs'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },
}))
