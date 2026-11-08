import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { Conversion, ConversionInput } from '@core/types/conversion'
import { ConversionSchema } from '@core/schemas/conversion.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'

const conversionResponse = ConversionSchema.passthrough()
const conversionListResponse = createApiListResponseSchema(conversionResponse)

/**
 * Every field the conversion detail screen draws. The API only sends what is
 * asked for by name, so a field missing here renders as a dash.
 */
const DETAIL_FIELDS = [
  'id',
  'engagementId',
  'transactionId',
  'obligationId',
  'status',
  'type',
  'dateCreated',
  'dateModified',
  'amount',
  'collaboratorId',
  'collaboratorName',
  'programId',
  'programName',
  'engagementScore',
  'engagementStatus',
  'transactionStatus',
  'transactionTotal',
  'transactionSource',
  'transactionSourceId',
  'obligationValue',
  'obligationStatus',
  'draftObligationId',
  'obligationAwardType',
  'obligationHoldReason',
  'isTest',
].join(',')

export interface ListConversionsParams {
  // Offset-based pagination (preferred)
  offset?: number
  number?: number
  // Page-based pagination (backward compat - converted to offset/number)
  page?: number
  perPage?: number
  // Filters
  search?: string
  status?: string
  type?: string
  transactionId?: number
  collaboratorId?: number
  programId?: number
  /** The first and last day, both included, from a number on an analytics screen. */
  from?: string
  to?: string
  /** Keeps what a Conversions number counts. */
  noTest?: number
  orderBy?: string
  order?: 'asc' | 'desc'
}

export const conversionsApi = {
  /**
   * List conversions with pagination, filtering, and sorting.
   */
  list: (params?: ListConversionsParams) => {
    const perPage = params?.perPage ?? params?.number ?? 10
    const page = params?.page ?? 1
    const offset = params?.offset ?? (page - 1) * perPage
    const number = params?.number ?? perPage

    return api.get<ApiListResponse<Conversion>>('/conversions', {
      offset,
      number,
      s: params?.search,
      status: params?.status,
      type: params?.type,
      transactionId: params?.transactionId,
      collaboratorId: params?.collaboratorId,
      programId: params?.programId,
      from: params?.from,
      to: params?.to,
      noTest: params?.noTest,
      orderBy: params?.orderBy,
      order: params?.order,
    }).then(response => conversionListResponse.parse(response) as ApiListResponse<Conversion>)
  },

  /**
   * Get a single conversion by ID with extended fields.
   */
  get: (id: number) => api.get<Conversion>(`/conversions/${id}`, { fields: DETAIL_FIELDS })
    .then(response => conversionResponse.parse(response) as Conversion),

  /**
   * Create a new conversion.
   */
  create: (input: ConversionInput) =>
    api.post<Conversion>('/conversions', input)
      .then(response => conversionResponse.parse(response) as Conversion),

  /**
   * Update an existing conversion.
   */
  update: (id: number, input: ConversionInput) =>
    api.put<Conversion>(`/conversions/${id}`, input)
      .then(response => conversionResponse.parse(response) as Conversion),

  /**
   * Delete a conversion.
   */
  delete: (id: number) => api.delete<void>(`/conversions/${id}`),

  /**
   * Perform bulk action on multiple conversions.
   */
  bulk: (action: 'approve' | 'reject' | 'markPending' | 'delete' | 'permanent_delete', ids: number[]) =>
    api.post<{ success: boolean; affected: number }>('/conversions/bulk', { action, ids }),

  /**
   * Reject conversions, with the reason the member gave when there is one.
   * The reason is saved on each conversion as a note by that member, and
   * shows with the rejection in its activity.
   */
  reject: (ids: number[], reason?: string) =>
    api.post<{ success: boolean; affected: number }>('/conversions/reject', {
      ids,
      ...(reason && reason.trim() !== '' ? { reason: reason.trim() } : {}),
    }),
}
