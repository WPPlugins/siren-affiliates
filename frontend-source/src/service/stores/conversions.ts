import { createRequestSequence } from './request-sequence'
import { create } from 'zustand'
import { toast } from 'sonner'
import type { Conversion, ConversionInput } from '@core/types/conversion'
import { conversionsApi, type ListConversionsParams } from '@service/api/conversions'

interface ConversionsState {
  // Data
  items: Conversion[]
  total: number
  page: number
  perPage: number
  totalPages: number

  // Loading states
  isLoading: boolean
  isSubmitting: boolean
  error: string | null

  // Current item for detail view
  current: Conversion | null

  // Actions
  fetchList: (params?: ListConversionsParams) => Promise<void>
  fetchOne: (id: number) => Promise<void>
  create: (input: ConversionInput) => Promise<Conversion>
  update: (id: number, input: ConversionInput) => Promise<Conversion>
  delete: (id: number) => Promise<void>
  bulkApprove: (ids: number[]) => Promise<void>
  bulkReject: (ids: number[], reason?: string) => Promise<void>
  bulkMarkPending: (ids: number[]) => Promise<void>
  bulkDelete: (ids: number[]) => Promise<void>
  bulkPermanentDelete: (ids: number[]) => Promise<void>
  bulkRestore: (ids: number[]) => Promise<void>
  clearCurrent: () => void
  clearError: () => void
}

/** Orders this store's list requests, so a slow answer cannot overwrite a newer one. */
const listRequests = createRequestSequence()

export const useConversionsStore = create<ConversionsState>((set, get) => ({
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
    const request = listRequests.begin()
    set({ isLoading: true, error: null })
    try {
      const response = await conversionsApi.list(params)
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
        error: err instanceof Error ? err.message : 'Failed to fetch conversions',
        isLoading: false,
      })
    }
  },

  fetchOne: async (id) => {
    set({ isLoading: true, error: null, current: null })
    try {
      const conversion = await conversionsApi.get(id)
      set({ current: conversion, isLoading: false })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch conversion',
        isLoading: false,
      })
    }
  },

  create: async (input) => {
    set({ isSubmitting: true, error: null })
    try {
      const conversion = await conversionsApi.create(input)
      set({ isSubmitting: false })
      toast.success('Conversion created successfully')
      get().fetchList({ page: get().page, perPage: get().perPage })
      return conversion
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to create conversion'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  update: async (id, input) => {
    set({ isSubmitting: true, error: null })
    try {
      const conversion = await conversionsApi.update(id, input)
      set({ current: conversion, isSubmitting: false })
      toast.success('Conversion updated successfully')
      get().fetchList({ page: get().page, perPage: get().perPage })
      return conversion
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update conversion'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  delete: async (id) => {
    set({ isSubmitting: true, error: null })
    try {
      await conversionsApi.delete(id)
      set({ isSubmitting: false })
      toast.success('Conversion moved to Trash')
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete conversion'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  clearCurrent: () => set({ current: null }),

  clearError: () => set({ error: null }),

  bulkApprove: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await conversionsApi.bulk('approve', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} conversion(s) approved`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to approve conversions'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkReject: async (ids, reason) => {
    set({ isSubmitting: true, error: null })
    try {
      await conversionsApi.reject(ids, reason)
      set({ isSubmitting: false })
      toast.success(`${ids.length} conversion(s) rejected`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to reject conversions'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkMarkPending: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await conversionsApi.bulk('markPending', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} conversion(s) marked as pending`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update conversions'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await conversionsApi.bulk('delete', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} conversion(s) moved to Trash`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete conversions'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkPermanentDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      const result = await conversionsApi.bulk('permanent_delete', ids)
      set({ isSubmitting: false })
      toast.success(`${result.affected} conversion(s) permanently deleted`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to permanently delete conversions'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkRestore: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await conversionsApi.bulk('markPending', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} conversion(s) restored`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to restore conversions'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },
}))
