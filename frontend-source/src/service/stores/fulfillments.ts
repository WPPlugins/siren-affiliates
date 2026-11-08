import { createRequestSequence } from './request-sequence'
import { create } from 'zustand'
import { toast } from 'sonner'
import type { AutofulfillResult, Fulfillment } from '@core/types/fulfillment'
import { announcePayoutsChanged } from '@service/api/payout-events'
import { fulfillmentsApi, type ListFulfillmentsParams } from '@service/api/fulfillments'

interface FulfillmentsState {
  // Data
  items: Fulfillment[]
  total: number
  page: number
  perPage: number
  totalPages: number

  // Loading states
  isLoading: boolean
  isSubmitting: boolean
  error: string | null

  // Current item for view
  current: Fulfillment | null

  // Last used list params for refresh after mutations
  lastListParams: ListFulfillmentsParams | null

  // Actions
  fetchList: (params?: ListFulfillmentsParams) => Promise<void>
  fetchOne: (id: number) => Promise<void>
  /**
   * Read the list again with its last params, and show the answer in place.
   * No spinner and no error page: a failed read leaves the rows as they are.
   */
  refreshList: () => Promise<void>
  /** The same for the open fulfillment. */
  refreshCurrent: (id: number) => Promise<void>
  update: (id: number, input: Partial<Fulfillment>) => Promise<Fulfillment>
  bulkProcess: (ids: number[]) => Promise<void>
  bulkComplete: (ids: number[]) => Promise<void>
  bulkFail: (ids: number[]) => Promise<void>
  bulkDelete: (ids: number[]) => Promise<void>
  fulfillPayouts: (fulfillmentId: number, payoutIds?: number[]) => Promise<void>
  exportPayouts: (payoutIds: number[], markAsPaid?: boolean) => Promise<void>
  bulkPayouts: (fulfillmentId: number, action: 'markPaid' | 'markUnpaid', payoutIds: number[]) => Promise<void>
  retryPayout: (fulfillmentId: number, payoutId: number) => Promise<void>
  /**
   * Send the unpaid and failed payouts of the given fulfillments through
   * their currency's autofulfiller. Refreshes the open fulfillment when its
   * id is given, the list otherwise. Resolves to the server's answer, or to
   * null when the request failed, which a toast already reported.
   */
  autofulfill: (fulfillmentIds: number[], openFulfillmentId?: number) => Promise<AutofulfillResult | null>
  clearCurrent: () => void
  clearError: () => void
}

/** Orders this store's list requests, so a slow answer cannot overwrite a newer one. */
const listRequests = createRequestSequence()

/** The same for the open fulfillment, so a slow refresh cannot undo a newer load. */
const detailRequests = createRequestSequence()

export const useFulfillmentsStore = create<FulfillmentsState>((set, get) => ({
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
      const response = await fulfillmentsApi.list(params)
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
        error: err instanceof Error ? err.message : 'Failed to fetch fulfillments',
        isLoading: false,
      })
    }
  },

  fetchOne: async (id) => {
    const request = detailRequests.begin()
    set({ isLoading: true, error: null, current: null })
    try {
      const fulfillment = await fulfillmentsApi.get(id)
      if (!detailRequests.isCurrent(request)) return
      set({ current: fulfillment, isLoading: false })
    } catch (err) {
      if (!detailRequests.isCurrent(request)) return
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch fulfillment',
        isLoading: false,
      })
    }
  },

  refreshList: async () => {
    // A load in flight owns the list, and only its answer clears isLoading.
    if (get().isLoading) return
    const request = listRequests.begin()
    try {
      const response = await fulfillmentsApi.list(get().lastListParams || { page: get().page, perPage: get().perPage })
      if (!listRequests.isCurrent(request)) return
      set({
        items: response.items,
        total: response.total,
        page: response.page,
        perPage: response.perPage,
        totalPages: response.totalPages,
      })
    } catch {
      // The next refresh tries again.
    }
  },

  refreshCurrent: async (id) => {
    // Nothing open means a load is in flight or the screen has closed.
    if (get().current?.id !== id) return
    const request = detailRequests.begin()
    try {
      const fulfillment = await fulfillmentsApi.get(id)
      if (!detailRequests.isCurrent(request) || get().current?.id !== id) return
      set({ current: fulfillment })
    } catch {
      // The next refresh tries again.
    }
  },

  update: async (id, input) => {
    set({ isSubmitting: true, error: null })
    try {
      const fulfillment = await fulfillmentsApi.update(id, input)
      announcePayoutsChanged()
      set({ current: fulfillment, isSubmitting: false })
      toast.success('Fulfillment updated successfully')
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
      return fulfillment
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update fulfillment'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkProcess: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await fulfillmentsApi.bulk('process', ids)
      announcePayoutsChanged()
      set({ isSubmitting: false })
      toast.success(`${ids.length} fulfillment(s) processing started`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to process fulfillments'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkComplete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await fulfillmentsApi.bulk('complete', ids)
      announcePayoutsChanged()
      set({ isSubmitting: false })
      toast.success(`${ids.length} fulfillment(s) marked as complete`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update fulfillments'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkFail: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await fulfillmentsApi.bulk('fail', ids)
      announcePayoutsChanged()
      set({ isSubmitting: false })
      toast.success(`${ids.length} fulfillment(s) marked as failed`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update fulfillments'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await fulfillmentsApi.bulk('delete', ids)
      announcePayoutsChanged()
      set({ isSubmitting: false })
      toast.success(`${ids.length} fulfillment(s) deleted`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete fulfillments'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  fulfillPayouts: async (fulfillmentId, payoutIds) => {
    set({ isSubmitting: true, error: null })
    try {
      // If no specific payoutIds provided, use all payouts from current fulfillment
      let idsToProcess = payoutIds
      if (!idsToProcess || idsToProcess.length === 0) {
        const current = get().current
        if (current?.payouts) {
          idsToProcess = current.payouts.map(p => p.id)
        }
      }

      if (!idsToProcess || idsToProcess.length === 0) {
        toast.error('No payouts to fulfill')
        set({ isSubmitting: false })
        return
      }

      // Export payouts as CSV and mark as paid
      const result = await fulfillmentsApi.exportPayouts(idsToProcess, true)
      announcePayoutsChanged()

      // Trigger CSV download
      if (result.csv) {
        const blob = new Blob([result.csv], { type: 'text/csv;charset=utf-8;' })
        const url = URL.createObjectURL(blob)
        const link = document.createElement('a')
        link.href = url
        link.download = result.filename || 'payouts_export.csv'
        document.body.appendChild(link)
        link.click()
        document.body.removeChild(link)
        URL.revokeObjectURL(url)
      }

      set({ isSubmitting: false })
      toast.success(`${result.exported} payout(s) exported, ${result.marked} marked as paid`)
      get().fetchOne(fulfillmentId)
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fulfill payouts'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  exportPayouts: async (payoutIds, markAsPaid = false) => {
    set({ isSubmitting: true, error: null })
    try {
      const result = await fulfillmentsApi.exportPayouts(payoutIds, markAsPaid)
      if (markAsPaid) announcePayoutsChanged()

      // Trigger CSV download
      if (result.csv) {
        const blob = new Blob([result.csv], { type: 'text/csv;charset=utf-8;' })
        const url = URL.createObjectURL(blob)
        const link = document.createElement('a')
        link.href = url
        link.download = result.filename || 'payouts_export.csv'
        document.body.appendChild(link)
        link.click()
        document.body.removeChild(link)
        URL.revokeObjectURL(url)
      }

      set({ isSubmitting: false })
      const message = markAsPaid
        ? `${result.exported} payout(s) exported, ${result.marked} marked as paid`
        : `${result.exported} payout(s) exported`
      toast.success(message)
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to export payouts'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkPayouts: async (fulfillmentId, action, payoutIds) => {
    set({ isSubmitting: true, error: null })
    try {
      await fulfillmentsApi.bulkPayouts(action, payoutIds)
      announcePayoutsChanged()
      set({ isSubmitting: false })
      const actionLabel = action === 'markPaid' ? 'marked as paid' : 'marked as unpaid'
      toast.success(`${payoutIds.length} payout(s) ${actionLabel}`)
      get().fetchOne(fulfillmentId)
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update payouts'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  retryPayout: async (fulfillmentId, payoutId) => {
    set({ isSubmitting: true })
    try {
      const result = await fulfillmentsApi.retryPayout(payoutId)
      announcePayoutsChanged()
      set({ isSubmitting: false })
      if (result.status === 'paid') {
        toast.success(`Payout #${payoutId} was paid`)
      } else {
        // The attempt runs on the background worker, so the payout still
        // reads as failed for a few seconds.
        toast.success(`Payout #${payoutId} is being sent again. Reload in a moment to see the result.`)
      }
      get().fetchOne(fulfillmentId)
    } catch (err) {
      // Not stored as the screen error: that would replace the whole
      // fulfillment with an error page over one payout's retry.
      const message = err instanceof Error ? err.message : 'Failed to retry payout'
      set({ isSubmitting: false })
      toast.error(message)
    }
  },

  autofulfill: async (fulfillmentIds, openFulfillmentId) => {
    set({ isSubmitting: true })
    try {
      const result = await fulfillmentsApi.autofulfill(fulfillmentIds)
      announcePayoutsChanged()
      set({ isSubmitting: false })
      if (openFulfillmentId !== undefined) {
        get().fetchOne(openFulfillmentId)
      } else {
        get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
      }
      return result
    } catch (err) {
      // Not stored as the screen error, which would replace the screen.
      const message = err instanceof Error ? err.message : 'Failed to send payouts'
      set({ isSubmitting: false })
      toast.error(message)
      return null
    }
  },

  clearCurrent: () => set({ current: null }),
  clearError: () => set({ error: null }),
}))
