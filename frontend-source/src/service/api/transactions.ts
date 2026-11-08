import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { Transaction } from '@core/types/transaction'
import { TransactionSchema } from '@core/schemas/transaction.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'

const transactionResponse = TransactionSchema.passthrough()
const transactionListResponse = createApiListResponseSchema(transactionResponse)

export interface ListTransactionsParams {
  // Offset-based pagination (preferred)
  offset?: number
  number?: number
  // Page-based pagination (backward compat - converted to offset/number)
  page?: number
  perPage?: number
  // Filters
  search?: string
  status?: string
  /** True for sales a conversion credits to a collaborator, false for the rest. */
  credited?: boolean
  /** The first and last day, both included, from a number on an analytics screen. */
  from?: string
  to?: string
  currency?: string
  collaboratorId?: number
  refunded?: number
  /** Keeps what an attributed revenue number counts. */
  attributed?: number
  /** Keeps what a total revenue number counts. */
  counted?: number
  orderBy?: string
  order?: 'asc' | 'desc'
}

export interface TransactionDetailInput {
  name: string
  description?: string
  type: string
  value: number
  quantity: number
  units: string
}

export interface CreateTransactionInput {
  details: TransactionDetailInput[]
}

export interface CreditCollaboratorInput {
  transactionIds: number[]
  collaboratorId: number
}

export const transactionsApi = {
  /**
   * List transactions with pagination, search, filtering, and sorting.
   */
  list: (params?: ListTransactionsParams) => {
    const perPage = params?.perPage ?? params?.number ?? 10
    const page = params?.page ?? 1
    const offset = params?.offset ?? (page - 1) * perPage
    const number = params?.number ?? perPage

    return api.get<ApiListResponse<Transaction>>('/transactions', {
      offset,
      number,
      s: params?.search,
      status: params?.status,
      credited: params?.credited === undefined ? undefined : params.credited ? '1' : '0',
      from: params?.from,
      to: params?.to,
      currency: params?.currency,
      collaboratorId: params?.collaboratorId,
      refunded: params?.refunded,
      attributed: params?.attributed,
      counted: params?.counted,
      orderBy: params?.orderBy,
      order: params?.order,
      fields: 'id,status,dateCreated,details,totalValue,totalsByCurrency,currency,source,sourceId,sourcePropertyId,isTest',
    }).then(response => transactionListResponse.parse(response) as ApiListResponse<Transaction>)
  },

  /**
   * Get a single transaction by ID with full details.
   */
  get: (id: number) => api.get<Transaction>(`/transactions/${id}`, {
    fields: 'id,status,dateCreated,details,detailCount,totalValue,totalsByCurrency,totalQuantity,currency,refunds,refundedValue,isTest,source,sourceId,sourcePropertyId',
  }).then(response => transactionResponse.parse(response) as Transaction),

  /**
   * Create a new transaction with details.
   */
  create: (input: CreateTransactionInput) =>
    api.post<Transaction>('/transactions', input)
      .then(response => transactionResponse.parse(response) as Transaction),

  /**
   * Credit a collaborator with the specified transactions.
   */
  creditCollaborator: (input: CreditCollaboratorInput) =>
    api.post<{ success: boolean; affected: number }>('/transactions/credit-collaborator', input),
}
