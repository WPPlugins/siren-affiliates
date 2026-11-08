import { createRequestSequence } from './request-sequence'
import { create } from 'zustand'
import { toast } from 'sonner'
import type { Transaction } from '@core/types/transaction'
import { transactionsApi, type ListTransactionsParams, type CreateTransactionInput, type CreditCollaboratorInput } from '@service/api/transactions'

interface TransactionsState {
  // Data
  items: Transaction[]
  total: number
  page: number
  perPage: number
  totalPages: number
  cappedAt: number | null

  // Loading states
  isLoading: boolean
  isSubmitting: boolean
  error: string | null

  // Current item for view
  current: Transaction | null

  // Actions
  fetchList: (params?: ListTransactionsParams) => Promise<void>
  fetchOne: (id: number) => Promise<void>
  create: (input: CreateTransactionInput) => Promise<Transaction>
  creditCollaborator: (input: CreditCollaboratorInput) => Promise<void>
  clearCurrent: () => void
  clearError: () => void
}

/** Orders this store's list requests, so a slow answer cannot overwrite a newer one. */
const listRequests = createRequestSequence()

export const useTransactionsStore = create<TransactionsState>((set) => ({
  // Initial state
  items: [],
  total: 0,
  page: 1,
  perPage: 10,
  totalPages: 0,
  cappedAt: null,
  isLoading: false,
  isSubmitting: false,
  error: null,
  current: null,

  fetchList: async (params) => {
    const request = listRequests.begin()
    set({ isLoading: true, error: null })
    try {
      const response = await transactionsApi.list(params)
      // A newer list request went out while this one was in flight. Its answer is the one to show.
      if (!listRequests.isCurrent(request)) return
      set({
        items: response.items,
        total: response.total,
        page: response.page,
        perPage: response.perPage,
        totalPages: response.totalPages,
        cappedAt: response.cappedAt ?? null,
        isLoading: false,
      })
    } catch (err) {
      if (!listRequests.isCurrent(request)) return
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch transactions',
        isLoading: false,
      })
    }
  },

  fetchOne: async (id) => {
    set({ isLoading: true, error: null, current: null })
    try {
      const transaction = await transactionsApi.get(id)
      set({ current: transaction, isLoading: false })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch transaction',
        isLoading: false,
      })
    }
  },

  create: async (input) => {
    set({ isSubmitting: true, error: null })
    try {
      const transaction = await transactionsApi.create(input)
      set({ isSubmitting: false })
      toast.success('Transaction created successfully')
      return transaction
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to create transaction'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  creditCollaborator: async (input) => {
    set({ isSubmitting: true, error: null })
    try {
      const result = await transactionsApi.creditCollaborator(input)
      set({ isSubmitting: false })
      toast.success(`Credited ${result.affected} transaction(s) to collaborator`)
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to credit collaborator'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  clearCurrent: () => set({ current: null }),
  clearError: () => set({ error: null }),
}))
