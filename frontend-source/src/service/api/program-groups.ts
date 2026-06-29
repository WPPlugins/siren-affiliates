import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { ProgramGroup, ProgramGroupInput } from '@core/types/program-group'
import { ProgramGroupSchema } from '@core/schemas/program-group.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'

const programGroupResponse = ProgramGroupSchema.passthrough()
const programGroupListResponse = createApiListResponseSchema(programGroupResponse)

/**
 * Transforms frontend ProgramGroupInput to backend API format.
 * Maps frontend field names to backend expected names.
 */
function transformInputForApi(input: ProgramGroupInput): Record<string, unknown> {
  const { programIds, ...rest } = input
  return {
    ...rest,
    programs: programIds,
  }
}

export interface ListProgramGroupsParams {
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

export const programGroupsApi = {
  /**
   * List program groups with pagination, search, and sorting.
   */
  list: (params?: ListProgramGroupsParams) => {
    const perPage = params?.perPage ?? params?.number ?? 10
    const page = params?.page ?? 1
    const offset = params?.offset ?? (page - 1) * perPage
    const number = params?.number ?? perPage

    return api.get<ApiListResponse<ProgramGroup>>('/program-groups', {
      fields: 'id,name,description,sorter,status,createdAt,updatedAt,programIds',
      offset,
      number,
      s: params?.search,
      status: params?.status,
      orderBy: params?.orderBy,
      order: params?.order,
    }).then(response => programGroupListResponse.parse(response) as ApiListResponse<ProgramGroup>)
  },

  /**
   * Get a single program group by ID.
   */
  get: (id: number) => api.get<ProgramGroup>(`/program-groups/${id}`, {
    fields: 'id,name,description,sorter,status,createdAt,updatedAt,programIds',
  }).then(response => programGroupResponse.parse(response) as ProgramGroup),

  /**
   * Create a new program group.
   */
  create: (input: ProgramGroupInput) =>
    api.post<ProgramGroup>('/program-groups', transformInputForApi(input))
      .then(response => programGroupResponse.parse(response) as ProgramGroup),

  /**
   * Update an existing program group.
   */
  update: (id: number, input: ProgramGroupInput) =>
    api.put<ProgramGroup>(`/program-groups/${id}`, transformInputForApi(input))
      .then(response => programGroupResponse.parse(response) as ProgramGroup),

  /**
   * Delete a program group.
   */
  delete: (id: number) => api.delete<void>(`/program-groups/${id}`),

  /**
   * Perform bulk action on multiple program groups.
   */
  bulk: (action: 'delete', ids: number[]) =>
    api.post<{ success: boolean; affected: number }>('/program-groups/bulk', { action, ids }),
}
