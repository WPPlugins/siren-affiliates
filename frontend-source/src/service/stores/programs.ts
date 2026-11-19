import { createRequestSequence } from './request-sequence'
import { create } from 'zustand'
import { toast } from 'sonner'
import type { Program, ProgramInput } from '@core/types/program'
import { programsApi, type ListProgramsParams, type ProgramBulkResult } from '@service/api/programs'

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
  /**
   * Saves the program, then reads it again, since the update answers the
   * program's own columns only. Resolves with the program as that read gives
   * it, which also becomes `current`, or null when the read failed after the
   * save, leaving `current` as it was.
   */
  update: (id: number, input: ProgramInput) => Promise<Program | null>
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

/**
 * Orders this store's single-record reads. The edit screen fills its form from `current`,
 * and a second answer for the same record would fill it again over what the person has typed.
 * Development builds mount a screen twice, so the screen reads the record twice, and the slower
 * answer can land well after the first. Only the newest read applies, and leaving the screen
 * drops the one in flight.
 */
const oneRequests = createRequestSequence()

const SKIP_REASONS: Record<string, string> = {
  STATUS_NOT_ALLOWED: "can't move from its current status",
  PROGRAM_UNREADABLE: "couldn't be read",
  STATUS_CHANGED: 'changed while this ran',
}

/**
 * Tells the person what a bulk move did. The route answers 200 even when it
 * moved nothing, so the count comes from `affected`, and each program it left
 * alone is named with the reason.
 */
function reportBulkMove(result: ProgramBulkResult, done: string, items: Program[]) {
  const name = (id: number) => items.find((program) => program.id === id)?.name ?? `#${id}`
  const left = [
    ...(result.notReady ?? []).map((id) => `${name(id)} isn't ready to go live`),
    ...(result.busy ?? []).map((id) => `${name(id)} is being saved right now`),
    ...(result.skipped ?? []).map((entry) => `${name(entry.id)} ${SKIP_REASONS[entry.reason] ?? "couldn't be moved"}`),
  ]
  const moved = `${result.affected} program(s) ${done}`

  if (left.length === 0) {
    toast.success(moved)
  } else if (result.affected > 0) {
    toast.warning(`${moved}. Not moved: ${left.join(', ')}.`)
  } else {
    toast.error(`No programs ${done}. ${left.join(', ')}.`)
  }
}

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
    const request = oneRequests.begin()
    set({ isLoading: true, error: null, current: null })
    try {
      const program = await programsApi.get(id)
      if (!oneRequests.isCurrent(request)) return
      set({ current: program, isLoading: false })
    } catch (err) {
      if (!oneRequests.isCurrent(request)) return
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
      await programsApi.update(id, input)
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update program'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
    toast.success('Program updated successfully')
    // Refresh the list
    get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })

    // The update answers the program's own columns, without its engagement types, incentive or filters.
    // The edit screen stays open and builds its cards from `current`, so the program is read again.
    const saved = await programsApi.get(id).catch(() => null)
    set(saved ? { current: saved, isSubmitting: false } : { isSubmitting: false })
    return saved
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

  clearCurrent: () => {
    oneRequests.begin()
    set({ current: null, isLoading: false })
  },

  clearError: () => set({ error: null }),

  bulkActivate: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      const result = await programsApi.bulk('activate', ids)
      set({ isSubmitting: false })
      reportBulkMove(result, 'activated', get().items)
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
      const result = await programsApi.bulk('deactivate', ids)
      set({ isSubmitting: false })
      reportBulkMove(result, 'deactivated', get().items)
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
      const result = await programsApi.bulk('restore', ids)
      set({ isSubmitting: false })
      reportBulkMove(result, 'restored', get().items)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to restore programs'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },
}))
