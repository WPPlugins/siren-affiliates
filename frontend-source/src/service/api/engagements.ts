import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { Engagement } from '@core/types/engagement'
import { EngagementSchema } from '@core/schemas/engagement.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'

const engagementResponse = EngagementSchema.passthrough()
const engagementListResponse = createApiListResponseSchema(engagementResponse)

/**
 * Every field the engagement list and detail screens draw. The linked names
 * and the conversion are only sent when asked for by name.
 */
const ENGAGEMENT_FIELDS = [
  'id',
  'opportunityId',
  'programId',
  'collaboratorId',
  'collaboratorName',
  'programName',
  'conversionId',
  'score',
  'status',
  'dateCreated',
  'dateModified',
].join(',')

export interface ListEngagementsParams {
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
  orderBy?: string
  order?: 'asc' | 'desc'
}

export const engagementsApi = {
  /**
   * List engagements with pagination, filtering, and sorting.
   */
  list: (params?: ListEngagementsParams) => {
    const perPage = params?.perPage ?? params?.number ?? 10
    const page = params?.page ?? 1
    const offset = params?.offset ?? (page - 1) * perPage
    const number = params?.number ?? perPage

    return api.get<ApiListResponse<Engagement>>('/engagements', {
      fields: ENGAGEMENT_FIELDS,
      offset,
      number,
      status: params?.status,
      collaboratorId: params?.collaboratorId,
      programId: params?.programId,
      from: params?.from,
      to: params?.to,
      orderBy: params?.orderBy,
      order: params?.order,
    }).then(response => engagementListResponse.parse(response) as ApiListResponse<Engagement>)
  },

  /**
   * Get a single engagement by ID.
   */
  get: (id: number) => api.get<Engagement>(`/engagements/${id}`, { fields: ENGAGEMENT_FIELDS })
    .then(response => engagementResponse.parse(response) as Engagement),
}
