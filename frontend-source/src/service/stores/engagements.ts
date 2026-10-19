import { createRequestSequence } from './request-sequence'
import { create } from 'zustand'
import type { Engagement } from '@core/types/engagement'
import { engagementsApi, type ListEngagementsParams } from '@service/api/engagements'

interface EngagementsState {
  // Data
  items: Engagement[]
  total: number
  page: number
  perPage: number
  totalPages: number

  // Loading states
  isLoading: boolean
  error: string | null

  // Current item for view
  current: Engagement | null

  // Actions
  fetchList: (params?: ListEngagementsParams) => Promise<void>
  fetchOne: (id: number) => Promise<void>
  clearCurrent: () => void
  clearError: () => void
}

/** Orders this store's list requests, so a slow answer cannot overwrite a newer one. */
const listRequests = createRequestSequence()

export const useEngagementsStore = create<EngagementsState>((set) => ({
  // Initial state
  items: [],
  total: 0,
  page: 1,
  perPage: 10,
  totalPages: 0,
  isLoading: false,
  error: null,
  current: null,

  fetchList: async (params) => {
    const request = listRequests.begin()
    set({ isLoading: true, error: null })
    try {
      const response = await engagementsApi.list(params)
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
        error: err instanceof Error ? err.message : 'Failed to fetch engagements',
        isLoading: false,
      })
    }
  },

  fetchOne: async (id) => {
    set({ isLoading: true, error: null, current: null })
    try {
      const engagement = await engagementsApi.get(id)
      set({ current: engagement, isLoading: false })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch engagement',
        isLoading: false,
      })
    }
  },

  clearCurrent: () => set({ current: null }),
  clearError: () => set({ error: null }),
}))
