import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type {
  CollaboratorGroup,
  CollaboratorGroupInput,
  CollaboratorGroupMember,
  CollaboratorGroupMemberInput,
  CollaboratorGroupStructureOption,
} from '@core/types/collaborator-group'
import {
  CollaboratorGroupSchema,
  CollaboratorGroupMemberSchema,
  CollaboratorGroupStructureOptionSchema,
} from '@core/schemas/collaborator-group.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'
import { z } from 'zod'

const MEMBER_LIST_FIELDS =
  'id,groupId,collaboratorId,metadata,collaboratorName,collaboratorEmail,collaboratorStatus,dateCreated'

export interface ListGroupMembersParams {
  page?: number
  perPage?: number
  offset?: number
  number?: number
  search?: string
  orderBy?: string
  order?: 'asc' | 'desc'
}

const collaboratorGroupResponse = CollaboratorGroupSchema.passthrough()
const collaboratorGroupListResponse = createApiListResponseSchema(collaboratorGroupResponse)
const collaboratorGroupMembersResponse = z.array(CollaboratorGroupMemberSchema.passthrough())
// The structures endpoint now uses the shared RegistryResponseInterceptor
// (matches every other registry endpoint), which wraps items in
// `{options: [...]}`. We unwrap on parse so callers continue receiving
// a plain array.
const collaboratorGroupStructuresResponse = z.object({
  options: z.array(CollaboratorGroupStructureOptionSchema),
})

// List endpoint stays lean — fetches the per-row member count for the table
// column but skips the full collaboratorIds set (loaded only by detail/edit).
const LIST_FIELDS = 'id,name,description,structure,dateCreated,dateModified,memberCount'
const DETAIL_FIELDS = 'id,name,description,structure,dateCreated,dateModified,memberCount,collaboratorIds,boundProgramIds,boundDistributorIds'

export interface ListCollaboratorGroupsParams {
  // Offset-based pagination (preferred)
  offset?: number
  number?: number
  // Page-based pagination (backward compat — converted to offset/number)
  page?: number
  perPage?: number
  // Filters
  search?: string
  structure?: string
  orderBy?: string
  order?: 'asc' | 'desc'
}

export const collaboratorGroupsApi = {
  list: (params?: ListCollaboratorGroupsParams) => {
    const perPage = params?.perPage ?? params?.number ?? 10
    const page = params?.page ?? 1
    const offset = params?.offset ?? (page - 1) * perPage
    const number = params?.number ?? perPage

    return api.get<ApiListResponse<CollaboratorGroup>>('/collaborator-groups', {
      fields: LIST_FIELDS,
      offset,
      number,
      s: params?.search,
      structure: params?.structure,
      orderBy: params?.orderBy,
      order: params?.order,
    }).then((response) => collaboratorGroupListResponse.parse(response) as ApiListResponse<CollaboratorGroup>)
  },

  get: (id: number) =>
    api.get<CollaboratorGroup>(`/collaborator-groups/${id}`, { fields: DETAIL_FIELDS })
      .then((response) => collaboratorGroupResponse.parse(response) as CollaboratorGroup),

  create: (input: CollaboratorGroupInput) =>
    api.post<CollaboratorGroup>('/collaborator-groups', input as unknown as Record<string, unknown>)
      .then((response) => collaboratorGroupResponse.parse(response) as CollaboratorGroup),

  update: (id: number, input: Partial<CollaboratorGroupInput>) =>
    api.put<CollaboratorGroup>(`/collaborator-groups/${id}`, input as unknown as Record<string, unknown>)
      .then((response) => collaboratorGroupResponse.parse(response) as CollaboratorGroup),

  delete: (id: number) => api.delete<void>(`/collaborator-groups/${id}`),

  listMembers: (id: number, params?: ListGroupMembersParams) => {
    const perPage = params?.perPage ?? params?.number ?? 25
    const page = params?.page ?? 1
    const offset = params?.offset ?? (page - 1) * perPage
    const number = params?.number ?? perPage

    const memberListResponseSchema = createApiListResponseSchema(
      CollaboratorGroupMemberSchema.passthrough()
    )

    return api.get<ApiListResponse<CollaboratorGroupMember>>(
      `/collaborator-groups/${id}/members`,
      {
        fields: MEMBER_LIST_FIELDS,
        offset,
        number,
        s: params?.search,
        orderBy: params?.orderBy,
        order: params?.order,
      }
    ).then((response) => memberListResponseSchema.parse(response) as ApiListResponse<CollaboratorGroupMember>)
  },

  addMembers: (id: number, members: CollaboratorGroupMemberInput[]) =>
    api.post<CollaboratorGroupMember[]>(
      `/collaborator-groups/${id}/members`,
      { members } as unknown as Record<string, unknown>
    ).then((response) => collaboratorGroupMembersResponse.parse(response) as CollaboratorGroupMember[]),

  removeMember: (groupId: number, collaboratorId: number) =>
    api.delete<void>(`/collaborator-groups/${groupId}/members/${collaboratorId}`),

  /** @deprecated Use addMembers + removeMember. Kept for the create flow. */
  setMembers: (id: number, members: CollaboratorGroupMemberInput[]) =>
    api.put<CollaboratorGroupMember[]>(`/collaborator-groups/${id}/members`, { members } as unknown as Record<string, unknown>)
      .then((response) => collaboratorGroupMembersResponse.parse(response) as CollaboratorGroupMember[]),

  getStructures: () =>
    api.get<{ options: CollaboratorGroupStructureOption[] }>('/collaborator-groups/structures')
      .then((response) => collaboratorGroupStructuresResponse.parse(response).options as CollaboratorGroupStructureOption[]),
}
