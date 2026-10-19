import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { Fulfillment, Payout } from '@core/types/fulfillment'
import { FulfillmentSchema, PayoutSchema } from '@core/schemas/fulfillment.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'
import { unshipped } from './unshipped'

const fulfillmentResponse = FulfillmentSchema.passthrough()
const fulfillmentListResponse = createApiListResponseSchema(fulfillmentResponse)
const payoutResponse = PayoutSchema.passthrough()
const payoutListResponse = createApiListResponseSchema(payoutResponse)

/**
 * The most ids one bulk request may carry. Matches the API's cap
 * (BulkIdsMiddleware::MAX_IDS), which answers 400 above it.
 */
export const BULK_IDS_PER_REQUEST = 500

/**
 * The most payouts one export request may name. Matches the API's cap
 * (Limits::MAX_EXPORT_IDS), which answers 400 above it.
 */
export const EXPORT_IDS_PER_REQUEST = 10000

/** What POST /payouts/export answers with. */
export interface PayoutExport {
  success: boolean
  csv: string
  filename: string
  exported: number
  marked: number
  /** Payouts left out because a store's migration brought them and its imported store credit waits for approval. */
  held?: number[]
  heldReason?: string
}

export interface ListFulfillmentsParams {
  // Offset-based pagination (preferred)
  offset?: number
  number?: number
  // Page-based pagination (backward compat - converted to offset/number)
  page?: number
  perPage?: number
  // Filters
  status?: string
  /**
   * Only fulfillments holding at least one payout in this status.
   * 'failed' lists the fulfillments that need attention.
   */
  payoutStatus?: string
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
      payoutStatus: params?.payoutStatus,
      orderBy: params?.orderBy,
      order: params?.order,
      fields: 'id,status,dateCreated,dateModified,payoutCount,paidCount,unpaidCount,failedCount,totalValue,currency',
    }).then(response => fulfillmentListResponse.parse(response) as ApiListResponse<Fulfillment>)
  },

  /**
   * Get a single fulfillment batch by ID, including its payouts.
   */
  get: (id: number) => api.get<Fulfillment>(`/fulfillments/${id}`, {
    fields: 'id,status,dateCreated,dateModified,payoutCount,paidCount,unpaidCount,failedCount,totalValue,currency,payouts',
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
   *
   * The API takes at most EXPORT_IDS_PER_REQUEST ids per call. A longer
   * selection goes up in several requests and comes back as one file: the
   * header row is kept from the first part only.
   */
  exportPayouts: async (payoutIds: number[], markAsPaid: boolean = true): Promise<PayoutExport> => {
    if (payoutIds.length <= EXPORT_IDS_PER_REQUEST) {
      return api.post<PayoutExport>('/payouts/export', { ids: payoutIds, markAsPaid })
    }

    const whole: PayoutExport = { success: true, csv: '', filename: '', exported: 0, marked: 0 }

    for (let start = 0; start < payoutIds.length; start += EXPORT_IDS_PER_REQUEST) {
      const part = await api.post<PayoutExport>('/payouts/export', {
        ids: payoutIds.slice(start, start + EXPORT_IDS_PER_REQUEST),
        markAsPaid,
      })

      if (part.csv) {
        whole.csv = whole.csv === '' ? part.csv : `${whole.csv}\n${part.csv.slice(part.csv.indexOf('\n') + 1)}`
        whole.filename = whole.filename || part.filename
      }
      whole.exported += part.exported ?? 0
      whole.marked += part.marked ?? 0
      if (part.held?.length) {
        whole.held = [...(whole.held ?? []), ...part.held]
        whole.heldReason = part.heldReason
      }
    }

    whole.filename = whole.filename || 'payouts_export.csv'

    return whole
  },

  /**
   * Perform bulk action on payouts.
   */
  bulkPayouts: async (action: 'markPaid' | 'markUnpaid', ids: number[]) => {
    // The fulfillment screen can select every payout in a batch, and the API
    // takes at most BULK_IDS_PER_REQUEST ids per call, so a long selection
    // goes up in several requests, one after the other.
    let affected = 0
    let held: number[] = []
    let heldReason: string | undefined
    for (let start = 0; start < ids.length; start += BULK_IDS_PER_REQUEST) {
      const result = await api.post<{ success: boolean; affected: number; held?: number[]; heldReason?: string }>(
        '/payouts/bulk',
        {
          action,
          ids: ids.slice(start, start + BULK_IDS_PER_REQUEST),
        }
      )
      affected += result?.affected ?? 0
      if (result?.held?.length) {
        held = [...held, ...result.held]
        heldReason = result.heldReason
      }
    }
    return held.length > 0 ? { success: true, affected, held, heldReason } : { success: true, affected }
  },

  /**
   * Send a failed automatic payout again. The same payout is retried, so no
   * duplicate is created. The attempt runs in the background, which is why
   * the status in the answer is usually still 'failed'. Automatic payouts
   * ship with Essentials and up, and so does the retry route.
   */
  retryPayout: import.meta.env.FEATURE_AUTOFULFILLERS
    ? (id: number) => api.post<{ id: number; status: string }>(`/payouts/${id}/retry`, {})
    : /* @__PURE__ */ unshipped<{ retryPayout: (id: number) => Promise<{ id: number; status: string }> }>('Automatic payouts').retryPayout,

  /**
   * List payouts with optional filtering by collaborator.
   */
  getPayouts: (params?: { collaboratorId?: number; page?: number; perPage?: number }) =>
    api.get<ApiListResponse<Payout>>('/payouts', params)
      .then(response => payoutListResponse.parse(response) as ApiListResponse<Payout>),
}
