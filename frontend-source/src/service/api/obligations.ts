import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { Obligation, ObligationInput } from '@core/types/obligation'
import type { GenerateFulfillmentsResponse } from '@core/types/fulfillment'
import { ObligationSchema } from '@core/schemas/obligation.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'

const obligationResponse = ObligationSchema.passthrough()
const obligationListResponse = createApiListResponseSchema(obligationResponse)

export interface ListObligationsParams {
  // Offset-based pagination (preferred)
  offset?: number
  number?: number
  // Page-based pagination (backward compat - converted to offset/number)
  page?: number
  perPage?: number
  // Filters
  status?: string
  collaboratorId?: number
  programId?: number
  /** The first and last day, both included, from a number on an analytics screen. */
  from?: string
  to?: string
  /** The currency of the reward. */
  awardType?: string
  /** Keeps what a Rewards earned number counts. */
  earned?: number
  /** Keeps the rewards that wait for their collaborator to be active. */
  heldUntilActive?: number
  payoutId?: number
  orderBy?: string
  order?: 'asc' | 'desc'
}

/**
 * Every field the obligation detail screen draws. The API only sends what is
 * asked for by name, so a field missing here renders as a dash.
 */
const DETAIL_FIELDS = [
  'id',
  'collaboratorId',
  'status',
  'awardType',
  'value',
  'payoutId',
  'dateCreated',
  'dateModified',
  'collaboratorName',
  'collaboratorEmail',
  'conversionId',
  'conversionType',
  'conversionDate',
  'conversionAmount',
  'programId',
  'programName',
  'fulfillmentId',
  'payoutStatus',
  'payoutDate',
  'supersededBy',
  'supersedes',
  'holdReason',
  'isTest',
  'heldUntilActive',
].join(',')

export const obligationsApi = {
  /**
   * List obligations with pagination, filtering, and sorting.
   */
  list: (params?: ListObligationsParams) => {
    const perPage = params?.perPage ?? params?.number ?? 10
    const page = params?.page ?? 1
    const offset = params?.offset ?? (page - 1) * perPage
    const number = params?.number ?? perPage

    return api.get<ApiListResponse<Obligation>>('/obligations', {
      offset,
      number,
      status: params?.status,
      collaboratorId: params?.collaboratorId,
      programId: params?.programId,
      payoutId: params?.payoutId,
      from: params?.from,
      to: params?.to,
      awardType: params?.awardType,
      earned: params?.earned,
      heldUntilActive: params?.heldUntilActive,
      orderBy: params?.orderBy,
      order: params?.order,
      fields: 'id,collaboratorId,collaboratorName,collaboratorEmail,status,awardType,value,payoutId,dateCreated,dateModified,isTest,holdReason,heldUntilActive',
    }).then(response => obligationListResponse.parse(response) as ApiListResponse<Obligation>)
  },

  /**
   * Get a single obligation by ID.
   */
  get: (id: number) => api.get<Obligation>(`/obligations/${id}`, { fields: DETAIL_FIELDS })
    .then(response => obligationResponse.parse(response) as Obligation),

  /**
   * Update an obligation's status.
   */
  update: (id: number, input: ObligationInput) =>
    api.put<Obligation>(`/obligations/${id}`, input)
      .then(response => obligationResponse.parse(response) as Obligation),

  /**
   * Perform bulk action on multiple obligations.
   */
  bulk: (action: 'approve' | 'reject' | 'markComplete' | 'restore' | 'delete' | 'permanent_delete', ids: number[]) =>
    api.post<{ success: boolean; affected: number }>('/obligations/bulk', { action, ids }),

  /**
   * Generate fulfillments from selected obligations.
   * Obligations are grouped by currency - each fulfillment handles one currency.
   */
  generateFulfillments: (obligationIds: number[]) =>
    api.post<GenerateFulfillmentsResponse>(
      '/fulfillments/generate',
      { obligationIds }
    ),
}
