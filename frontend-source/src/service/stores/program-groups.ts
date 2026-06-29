import { create } from 'zustand'
import { toast } from 'sonner'
import type { ProgramGroup, ProgramGroupInput } from '@core/types/program-group'
import { programGroupsApi, type ListProgramGroupsParams } from '@service/api/program-groups'

interface ProgramGroupsState {
  // Data
  items: ProgramGroup[]
  total: number
  page: number
  perPage: number
  totalPages: number

  // Loading states
  isLoading: boolean
  isSubmitting: boolean
  error: string | null

  // Current item for edit/view
  current: ProgramGroup | null

  // Actions
  fetchList: (params?: ListProgramGroupsParams) => Promise<void>
  fetchOne: (id: number) => Promise<void>
  create: (input: ProgramGroupInput) => Promise<ProgramGroup>
  update: (id: number, input: ProgramGroupInput) => Promise<ProgramGroup>
  delete: (id: number) => Promise<void>
  bulkDelete: (ids: number[]) => Promise<void>
  clearCurrent: () => void
  clearError: () => void
}

export const useProgramGroupsStore = create<ProgramGroupsState>((set, get) => ({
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

  fetchList: async (params) => {
    set({ isLoading: true, error: null })
    try {
      const response = await programGroupsApi.list(params)
      set({
        items: response.items,
        total: response.total,
        page: response.page,
        perPage: response.perPage,
        totalPages: response.totalPages,
        isLoading: false,
      })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch program groups',
        isLoading: false,
      })
    }
  },

  fetchOne: async (id) => {
    set({ isLoading: true, error: null, current: null })
    try {
      const group = await programGroupsApi.get(id)
      set({ current: group, isLoading: false })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch program group',
        isLoading: false,
      })
    }
  },

  create: async (input) => {
    set({ isSubmitting: true, error: null })
    try {
      const group = await programGroupsApi.create(input)
      set({ isSubmitting: false })
      toast.success('Program group created successfully')
      // Refresh the list
      get().fetchList({ page: get().page, perPage: get().perPage })
      return group
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to create program group'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  update: async (id, input) => {
    set({ isSubmitting: true, error: null })
    try {
      const group = await programGroupsApi.update(id, input)
      set({ current: group, isSubmitting: false })
      toast.success('Program group updated successfully')
      // Refresh the list
      get().fetchList({ page: get().page, perPage: get().perPage })
      return group
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update program group'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  delete: async (id) => {
    set({ isSubmitting: true, error: null })
    try {
      await programGroupsApi.delete(id)
      set({ isSubmitting: false })
      toast.success('Program group deleted successfully')
      // Refresh the list
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete program group'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  clearCurrent: () => set({ current: null }),

  clearError: () => set({ error: null }),

  bulkDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await programGroupsApi.bulk('delete', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} program group(s) deleted`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete program groups'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },
}))
