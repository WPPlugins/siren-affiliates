import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { Distributor, DistributorInput } from '@core/types/distributor'
import { DistributorSchema } from '@core/schemas/distributor.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'

const distributorResponse = DistributorSchema.passthrough()
const distributorListResponse = createApiListResponseSchema(distributorResponse)

function normalizeIdList(value: unknown): string[] | undefined {
  if (!Array.isArray(value)) return undefined
  return value
    .map((a) => {
      if (typeof a === 'string') return a
      if (a && typeof a === 'object') return String((a as Record<string, unknown>).type || '')
      return ''
    })
    .filter(Boolean)
}

/**
 * Normalize registry-id fields (post-allocation actions, metric filters) into plain string id
 * lists. Resolvers may return `{ type: string }` objects (recipe round-trip shape) or flat
 * strings; the form works with a flat id list.
 */
function normalizePostAllocationActions<T extends Partial<Distributor>>(distributor: T): T {
  const normalizedActions = normalizeIdList((distributor as Record<string, unknown>).postAllocationActions)
  const normalizedFilters = normalizeIdList((distributor as Record<string, unknown>).metricFilters)
  return {
    ...distributor,
    ...(normalizedActions !== undefined && { postAllocationActions: normalizedActions }),
    ...(normalizedFilters !== undefined && { metricFilters: normalizedFilters }),
  }
}

export interface ListDistributorsParams {
  // Offset-based pagination (preferred)
  offset?: number
  number?: number
  // Page-based pagination (backward compat - converted to offset/number)
  page?: number
  perPage?: number
  // Filters
  search?: string
  status?: string
  orderBy?: string
  order?: 'asc' | 'desc'
}

export const distributorsApi = {
  /**
   * List distributors with pagination, search, filtering, and sorting.
   */
  list: (params?: ListDistributorsParams) => {
    const perPage = params?.perPage ?? params?.number ?? 10
    const page = params?.page ?? 1
    const offset = params?.offset ?? (page - 1) * perPage
    const number = params?.number ?? perPage

    return api.get<ApiListResponse<Distributor>>('/distributors', {
      offset,
      number,
      s: params?.search,
      status: params?.status,
      orderBy: params?.orderBy,
      order: params?.order,
    }).then(response => distributorListResponse.parse(response) as ApiListResponse<Distributor>)
  },

  /**
   * Get a single distributor by ID.
   *
   * Field list is explicit so Plus-only resolvers (collaboratorGroupId,
   * collaboratorIds) come back when the tier is installed.
   */
  get: (id: number) => api.get<Distributor>(`/distributors/${id}`, {
    fields: [
      'id',
      'name',
      'description',
      'distributionResolver',
      'distributionPoolResolver',
      'status',
      'units',
      'revenuePercentage',
      'schedule',
      'engagementTypes',
      'transactionCompilers',
      'lineItemFilters',
      'postAllocationActions',
      'metricFilters',
      'dateCreated',
      'dateModified',
      'collaboratorCount',
      'collaboratorGroupId',
      'collaboratorIds',
    ].join(','),
  }).then(normalizePostAllocationActions)
    .then(response => distributorResponse.parse(response) as Distributor),

  /**
   * Create a new distributor.
   */
  create: (input: DistributorInput) =>
    api.post<Distributor>('/distributors', input)
      .then(response => distributorResponse.parse(response) as Distributor),

  /**
   * Update an existing distributor.
   */
  update: (id: number, input: DistributorInput) =>
    api.put<Distributor>(`/distributors/${id}`, input)
      .then(response => distributorResponse.parse(response) as Distributor),

  /**
   * Delete a distributor.
   */
  delete: (id: number) => api.delete<void>(`/distributors/${id}`),

  /**
   * Perform bulk action on multiple distributors.
   */
  bulk: (action: 'activate' | 'deactivate' | 'restore' | 'delete' | 'permanent_delete', ids: number[]) =>
    api.post<{ success: boolean; affected: number }>('/distributors/bulk', { action, ids }),
}
