import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { AutofulfillResult, Fulfillment, Payout, WaitingPayoutPreview } from '@core/types/fulfillment'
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
}

export interface ListFulfillmentsParams {
  /** The first and last day a payout was paid, both included, from a number on an analytics screen. */
  from?: string
  to?: string
  /** Only fulfillments holding a payout in this currency. */
  currency?: string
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

export interface ListFailedPayoutsParams {
  page?: number
  perPage?: number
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
      from: params?.from,
      to: params?.to,
      currency: params?.currency,
      orderBy: params?.orderBy,
      order: params?.order,
      fields: 'id,status,dateCreated,dateModified,payoutCount,paidCount,unpaidCount,failedCount,waitingCount,totalValue,currency',
    }).then(response => fulfillmentListResponse.parse(response) as ApiListResponse<Fulfillment>)
  },

  /**
   * One page of the payouts whose last automatic attempt failed, one row per
   * payout. The API leaves the reason null for anyone but an org-wide session.
   */
  listFailedPayouts: (params?: ListFailedPayoutsParams) => {
    const perPage = params?.perPage ?? 10
    const page = params?.page ?? 1

    return api.get<ApiListResponse<Payout>>('/payouts', {
      status: 'failed',
      offset: (page - 1) * perPage,
      number: perPage,
      fields: 'id,status,value,currency,collaboratorId,collaboratorName,fulfillmentId,failureReason,dateFailed,dateCreated',
    }).then(response => payoutListResponse.parse(response) as ApiListResponse<Payout>)
  },

  /**
   * How many payouts failed, which is the row count of
   * {@link fulfillmentsApi.listFailedPayouts}. One row is asked for and only
   * the total is read.
   */
  countFailedPayouts: async (): Promise<number> => {
    const response = await api.get<{ total?: number }>('/payouts', { status: 'failed', number: 1, offset: 0, fields: 'id' })
    return Number(response?.total ?? 0)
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
    for (let start = 0; start < ids.length; start += BULK_IDS_PER_REQUEST) {
      const result = await api.post<{ success: boolean; affected: number }>('/payouts/bulk', {
        action,
        ids: ids.slice(start, start + BULK_IDS_PER_REQUEST),
      })
      affected += result?.affected ?? 0
    }
    return { success: true, affected }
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
   * Send the unpaid and failed payouts of the given fulfillments through
   * each payout's currency's autofulfiller. Payouts the server leaves alone
   * come back with the reason. The attempts run in the background, so the
   * payouts read as unpaid for a moment. Automatic payouts ship with
   * Essentials and up, and so does this route.
   *
   * At most BULK_IDS_PER_REQUEST fulfillments go in one request. A longer
   * selection goes up in several, and the answers are added up into one.
   */
  autofulfill: import.meta.env.FEATURE_AUTOFULFILLERS
    ? async (fulfillmentIds: number[]): Promise<AutofulfillResult> => {
        const whole: AutofulfillResult = { dispatched: 0, dispatchedIds: [], skipped: [], skippedCounts: {} }

        for (let start = 0; start < fulfillmentIds.length; start += BULK_IDS_PER_REQUEST) {
          const part = await api.post<AutofulfillResult>('/payouts/autofulfill', {
            fulfillmentIds: fulfillmentIds.slice(start, start + BULK_IDS_PER_REQUEST),
          })

          whole.dispatched += part?.dispatched ?? 0
          whole.dispatchedIds.push(...(part?.dispatchedIds ?? []))
          whole.skipped.push(...(part?.skipped ?? []))
          for (const [reason, count] of Object.entries(part?.skippedCounts ?? {})) {
            const key = reason as keyof AutofulfillResult['skippedCounts']
            whole.skippedCounts[key] = (whole.skippedCounts[key] ?? 0) + (count ?? 0)
          }
        }

        return whole
      }
    : /* @__PURE__ */ unshipped<{ autofulfill: (fulfillmentIds: number[]) => Promise<AutofulfillResult> }>('Automatic payouts').autofulfill,

  /**
   * Which payouts a fulfillment made from these obligations would leave
   * waiting on their collaborators' Stripe or PayPal setup. Nothing is
   * created. Automatic payouts ship with Essentials and up, and so does
   * this route.
   */
  previewWaitingPayouts: import.meta.env.FEATURE_AUTOFULFILLERS
    ? (obligationIds: number[]) =>
        api.post<{ count: number; waiting: WaitingPayoutPreview[] }>('/payouts/waiting-preview', { obligationIds })
    : /* @__PURE__ */ unshipped<{
        previewWaitingPayouts: (obligationIds: number[]) => Promise<{ count: number; waiting: WaitingPayoutPreview[] }>
      }>('Automatic payouts').previewWaitingPayouts,

  /**
   * List payouts with optional filtering by collaborator.
   */
  getPayouts: (params?: { collaboratorId?: number; page?: number; perPage?: number }) =>
    api.get<ApiListResponse<Payout>>('/payouts', params)
      .then(response => payoutListResponse.parse(response) as ApiListResponse<Payout>),
}
