import { api } from './client'
import type { DeletionBlockers } from '@service/components/DeleteConfirmDialog'
import type { ApiListResponse } from '@core/types/api'
import type { Collaborator, CollaboratorCustomFields, CollaboratorInput } from '@core/types/collaborator'
import { CollaboratorCustomFieldsSchema, CollaboratorSchema } from '@core/schemas/collaborator.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'

const collaboratorResponse = CollaboratorSchema.passthrough()
const collaboratorListResponse = createApiListResponseSchema(collaboratorResponse)

/**
 * Transforms frontend CollaboratorInput to backend API format.
 * Maps frontend field names to backend expected names.
 */
function transformInputForApi(input: CollaboratorInput): Record<string, unknown> {
  const { programIds, groupIds, distributorIds, ...rest } = input
  return {
    ...rest,
    programs: programIds,
    groups: groupIds,
    distributors: distributorIds,
  }
}

/**
 * Default fields returned for list operations.
 * Backend requires explicit field selection.
 */
const BASE_LIST_FIELDS = [
  'id',
  'fullName',
  'nickname',
  'email',
  'status',
  'referralCode',
  'programs',
  'programIds',
  'groupIds',
  'distributors',
  'unfulfilledObligationCount',
  'fulfilledObligationCount',
  'engagementsCount',
  'dateCreated',
  // Where an invited person's invitation stands. Null for everyone else.
  'invitation',
]

/**
 * Default fields returned for single-collaborator GET. The edit screen needs
 * programIds and groupIds to seed the picker selections, so they're requested
 * explicitly alongside the human-readable program objects.
 */
const DEFAULT_DETAIL_FIELDS = [
  'id',
  'fullName',
  'nickname',
  'email',
  'status',
  'referralCode',
  'programs',
  'programIds',
  'groupIds',
  // The groups as id and name pairs, for the detail screen.
  'groups',
  'distributors',
  // Which of those programs and distributors are their own, and not given
  // by a group. The edit screen sends back only these.
  'ownProgramIds',
  'ownDistributorIds',
  'aliases',
  'unfulfilledObligationCount',
  'fulfilledObligationCount',
  'engagementsCount',
  'dateCreated',
  'dateModified',
  // The custom fields the merchant keeps about them, by key.
  'fields',
]

export interface ListCollaboratorsParams {
  // Offset-based pagination (preferred)
  offset?: number
  number?: number
  // Page-based pagination (backward compat - converted to offset/number)
  page?: number
  perPage?: number
  // Filters
  search?: string
  status?: string
  programId?: number
  /** Only collaborators this distributor covers, picked directly or through its bound group. */
  distributorId?: number
  /** Only these collaborators, as ids joined by commas. A set from an analytics screen. */
  id?: string
  /** Query arguments a paid edition's filter adds, sent as they are. */
  query?: Record<string, number>
  /** Fields to ask for beyond the default ones, which a paid edition's list reads. */
  extraFields?: string[]
  orderBy?: string
  order?: 'asc' | 'desc'
  fields?: string[]
}

export const collaboratorsApi = {
  /**
   * List collaborators with pagination, search, filtering, and sorting.
   */
  list: (params?: ListCollaboratorsParams) => {
    const perPage = params?.perPage ?? params?.number ?? 10
    const page = params?.page ?? 1
    const offset = params?.offset ?? (page - 1) * perPage
    const number = params?.number ?? perPage

    return api.get<ApiListResponse<Collaborator>>('/collaborators', {
      offset,
      number,
      s: params?.search,
      status: params?.status,
      programId: params?.programId,
      distributorId: params?.distributorId,
      id: params?.id,
      ...params?.query,
      orderBy: params?.orderBy,
      order: params?.order,
      fields: (params?.fields ?? [...BASE_LIST_FIELDS, ...(params?.extraFields ?? [])]).join(','),
    }).then(response => collaboratorListResponse.parse(response) as ApiListResponse<Collaborator>)
  },

  /**
   * Get a single collaborator by ID.
   * Includes creditBalances for the detail view.
   */
  get: (id: number) => api.get<Collaborator>(`/collaborators/${id}`, {
    fields: [...DEFAULT_DETAIL_FIELDS, 'creditBalances'].join(','),
  }).then(response => collaboratorResponse.parse(response) as Collaborator),

  /**
   * Create a new collaborator.
   */
  create: (input: CollaboratorInput) =>
    api.post<Collaborator>('/collaborators', transformInputForApi(input))
      .then(response => collaboratorResponse.parse(response) as Collaborator),

  /**
   * Update an existing collaborator.
   */
  update: (id: number, input: CollaboratorInput) =>
    api.put<Collaborator>(`/collaborators/${id}`, transformInputForApi(input))
      .then(response => collaboratorResponse.parse(response) as Collaborator),

  /**
   * Set custom fields on a collaborator. Keys left out keep their values,
   * and an empty value removes its key. Resolves with every custom field
   * the collaborator now holds.
   */
  updateFields: (id: number, fields: CollaboratorCustomFields) =>
    api.put<{ fields?: unknown }>(`/collaborators/${id}`, { fields })
      .then(response => CollaboratorCustomFieldsSchema.parse(response.fields ?? {}) as CollaboratorCustomFields),

  /**
   * Delete a collaborator.
   */
  delete: (id: number) => api.delete<void>(`/collaborators/${id}`),

  /**
   * What the collaborator still has attached: unpaid payouts, rewards that
   * have not been paid out, unspent credit. A permanent delete is refused
   * while any of it exists.
   */
  deletionBlockers: (id: number) =>
    api.get<DeletionBlockers>(`/collaborators/${id}/deletion-blockers`),

  /**
   * Perform bulk action on multiple collaborators.
   */
  bulk: (
    action:
      | 'activate'
      | 'reject'
      | 'deactivate'
      | 'restore'
      | 'delete'
      | 'permanent_delete'
      | 'addToProgram'
      | 'removeFromProgram'
      | 'addToDistributor'
      | 'removeFromDistributor'
      | 'sendSignupEmail',
    ids: number[],
    extra?: { programId?: number; distributorId?: number }
  ) =>
    api.post<{ success: boolean; affected: number }>('/collaborators/bulk', {
      action,
      ids,
      programId: extra?.programId,
      distributorId: extra?.distributorId,
    }),

  /**
   * Send an invited person their invitation again, with a fresh link. It
   * counts toward the day's invitation allowance.
   */
  resendInvitation: (id: number) =>
    api.post<{ queued: number; remaining: number }>(`/collaborators/${id}/invitation/resend`, {}),

  /**
   * Cancel an invitation. The invited person comes off the list and the
   * link in their email stops working.
   */
  cancelInvitation: (id: number) => api.delete<void>(`/collaborators/${id}/invitation`),

  /**
   * Generate a random, unique referral code.
   * The server validates the code is safe to use.
   */
  generateReferralCode: () =>
    api.get<{ code: string }>('/collaborators/generate-referral-code'),
}
