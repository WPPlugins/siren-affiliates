import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { Opportunity } from '@core/types/opportunity'

/** Fields fetched for customer (opportunity) views. */
const DEFAULT_FIELDS = ['id', 'status', 'displayLabel', 'lastTriggered', 'customerCollaborators']

export interface ListOpportunitiesParams {
  /** List only the customers owned by this collaborator (resolved via mappings server-side). */
  collaboratorId?: number
  status?: string
  offset?: number
  number?: number
  fields?: string[]
}

export const opportunitiesApi = {
  /**
   * List opportunities (customers). Pass `collaboratorId` to list the customers a collaborator
   * owns.
   */
  list: (params?: ListOpportunitiesParams) =>
    api.get<ApiListResponse<Opportunity>>('/opportunities', {
      collaboratorId: params?.collaboratorId,
      status: params?.status,
      offset: params?.offset ?? 0,
      number: params?.number ?? 50,
      fields: (params?.fields ?? DEFAULT_FIELDS).join(','),
    }),

  get: (id: number) =>
    api.get<Opportunity>(`/opportunities/${id}`, { fields: DEFAULT_FIELDS.join(',') }),

  /**
   * Replace the full set of collaborators that own a customer. The backend interceptor treats
   * this as authoritative — omitted ids are unbound, an empty array clears all ownership.
   * `cascadeRejectOnUnbind` names unbound collaborators whose draft and pending obligations
   * from this customer are rejected in the same write.
   */
  update: (id: number, input: { customerCollaborators: number[]; cascadeRejectOnUnbind?: number[] }) =>
    api.put<Opportunity>(`/opportunities/${id}`, input),
}
