import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { Fulfillment, Payout } from '@core/types/fulfillment'
import { FulfillmentSchema, PayoutSchema } from '@core/schemas/fulfillment.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'

const fulfillmentResponse = FulfillmentSchema.passthrough()
const fulfillmentListResponse = createApiListResponseSchema(fulfillmentResponse)
const payoutResponse = PayoutSchema.passthrough()
const payoutListResponse = createApiListResponseSchema(payoutResponse)

export interface ListFulfillmentsParams {
  // Offset-based pagination (preferred)
  offset?: number
  number?: number
  // Page-based pagination (backward compat - converted to offset/number)
  page?: number
  perPage?: number
  // Filters
  status?: string
  orderBy?: string
  order?: 'asc' | 'desc'
}

export const fulfillmentsApi = {
  /**
   * List fulfillment batches with pagination, filtering, and sorting.
   */
  list: (params?: ListFulfillmentsParams) => {
    const perPage = params?.perPage ?? params?.number ?? 10
    const page = params?.page ?? 1
    const offset = params?.offset ?? (page - 1) * perPage
    const number = params?.number ?? perPage

    return api.get<ApiListResponse<Fulfillment>>('/fulfillments', {
      offset,
      number,
      status: params?.status,
      orderBy: params?.orderBy,
      order: params?.order,
      fields: 'id,status,dateCreated,dateModified,payoutCount,paidCount,unpaidCount,totalValue,currency',
    }).then(response => fulfillmentListResponse.parse(response) as ApiListResponse<Fulfillment>)
  },

  /**
   * Get a single fulfillment batch by ID, including its payouts.
   */
  get: (id: number) => api.get<Fulfillment>(`/fulfillments/${id}`, {
    fields: 'id,status,dateCreated,dateModified,payoutCount,paidCount,unpaidCount,totalValue,currency,payouts',
  }).then(response => fulfillmentResponse.parse(response) as Fulfillment),

  /**
   * Update a fulfillment batch.
   */
  update: (id: number, input: Partial<Fulfillment>) =>
    api.put<Fulfillment>(`/fulfillments/${id}`, input)
      .then(response => fulfillmentResponse.parse(response) as Fulfillment),

  /**
   * Perform bulk action on multiple fulfillments.
   */
  bulk: (action: 'process' | 'complete' | 'fail' | 'delete', ids: number[]) =>
    api.post<{ success: boolean; affected: number }>('/fulfillments/bulk', { action, ids }),

  /**
   * Export payouts as CSV and mark them as paid.
   * Returns CSV data that can be downloaded by the frontend.
   */
  exportPayouts: (payoutIds: number[], markAsPaid: boolean = true) =>
    api.post<{ success: boolean; csv: string; filename: string; exported: number; marked: number }>(
      '/payouts/export',
      { ids: payoutIds, markAsPaid }
    ),

  /**
   * Perform bulk action on payouts.
   */
  bulkPayouts: (action: 'markPaid' | 'markUnpaid', ids: number[]) =>
    api.post<{ success: boolean; affected: number }>('/payouts/bulk', { action, ids }),

  /**
   * List payouts with optional filtering by collaborator.
   */
  getPayouts: (params?: { collaboratorId?: number; page?: number; perPage?: number }) =>
    api.get<ApiListResponse<Payout>>('/payouts', params)
      .then(response => payoutListResponse.parse(response) as ApiListResponse<Payout>),
}
