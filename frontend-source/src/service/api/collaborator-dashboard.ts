/**
 * API module for the collaborator dashboard.
 *
 * This module wraps existing API endpoints for use in the collaborator dashboard,
 * automatically scoping requests to the current collaborator's data.
 */

import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { Collaborator } from '@core/types/collaborator'
import type { Engagement } from '@core/types/engagement'
import type { Obligation } from '@core/types/obligation'
import type {
  CollaboratorStats,
  CollaboratorCoupon,
  CollaboratorProfileInput,
} from '@core/types/collaborator-dashboard'

/**
 * Fields to request for the collaborator profile.
 */
const PROFILE_FIELDS = [
  'id',
  'email',
  'fullName',
  'nickname',
  'status',
  'referralCode',
  'aliases',
  'dateCreated',
  'dateModified',
]

/**
 * Fields to request for obligations (rewards) list.
 */
const OBLIGATIONS_FIELDS = [
  'id',
  'collaboratorId',
  'status',
  'awardType',
  'value',
  'programName',
  'conversionType',
  'conversionAmount',
  'dateCreated',
]

/**
 * Fields to request for engagements list.
 */
const ENGAGEMENTS_FIELDS = [
  'id',
  'collaboratorId',
  'programName',
  'type',
  'status',
  'score',
  'customerIdentifier',
  'dateCreated',
]

export interface ListParams {
  page?: number
  perPage?: number
  orderBy?: string
  order?: 'asc' | 'desc'
  status?: string
}

export const collaboratorDashboardApi = {
  /**
   * Get the current collaborator's profile.
   *
   * @param collaboratorId The collaborator ID (from sirenConfig)
   */
  getProfile: (collaboratorId: number) =>
    api.get<Collaborator>(`/collaborators/${collaboratorId}`, {
      fields: PROFILE_FIELDS.join(','),
    }),

  /**
   * Update the current collaborator's profile.
   *
   * @param collaboratorId The collaborator ID
   * @param input The fields to update (limited to what collaborators can edit)
   */
  updateProfile: (collaboratorId: number, input: CollaboratorProfileInput) =>
    api.put<Collaborator>(`/collaborators/${collaboratorId}`, input),

  /**
   * Get the current collaborator's rewards (obligations).
   *
   * The backend will automatically filter by collaboratorId via AutoFilterByOwnerMiddleware.
   *
   * @param collaboratorId The collaborator ID
   * @param params Pagination and filtering params
   */
  getRewards: (collaboratorId: number, params?: ListParams) => {
    const perPage = params?.perPage ?? 10
    const page = params?.page ?? 1
    const offset = (page - 1) * perPage

    return api.get<ApiListResponse<Obligation>>('/obligations', {
      offset,
      number: perPage,
      collaboratorId, // Explicit filter for clarity
      status: params?.status,
      orderBy: params?.orderBy ?? 'dateCreated',
      order: params?.order ?? 'desc',
      fields: OBLIGATIONS_FIELDS.join(','),
    })
  },

  /**
   * Get the current collaborator's engagements.
   *
   * The backend will automatically filter by collaboratorId via AutoFilterByOwnerMiddleware.
   *
   * @param collaboratorId The collaborator ID
   * @param params Pagination and filtering params
   */
  getEngagements: (collaboratorId: number, params?: ListParams) => {
    const perPage = params?.perPage ?? 10
    const page = params?.page ?? 1
    const offset = (page - 1) * perPage

    return api.get<ApiListResponse<Engagement>>('/engagements', {
      offset,
      number: perPage,
      collaboratorId, // Explicit filter for clarity
      status: params?.status,
      orderBy: params?.orderBy ?? 'dateCreated',
      order: params?.order ?? 'desc',
      fields: ENGAGEMENTS_FIELDS.join(','),
    })
  },

  /**
   * Get the current collaborator's coupons (aliases of type 'coupon').
   *
   * Coupons are fetched as part of the collaborator profile with the 'aliases' field.
   *
   * @param collaboratorId The collaborator ID
   */
  getCoupons: async (collaboratorId: number): Promise<CollaboratorCoupon[]> => {
    const profile = await api.get<Collaborator>(`/collaborators/${collaboratorId}`, {
      fields: 'aliases',
    })

    // Filter to only coupon-type aliases
    const aliases = (profile as { aliases?: CollaboratorCoupon[] }).aliases ?? []
    return aliases.filter((alias) => alias.type === 'coupon')
  },

  /**
   * Get dashboard statistics for the collaborator.
   *
   * This aggregates data from multiple endpoints to build a summary.
   *
   * @param collaboratorId The collaborator ID
   */
  getStats: async (collaboratorId: number): Promise<CollaboratorStats> => {
    // Fetch obligations and engagements in parallel
    const [pendingRewards, completedRewards, engagements] = await Promise.all([
      api.get<ApiListResponse<Obligation>>('/obligations', {
        collaboratorId,
        status: 'pending,approved',
        number: 1, // Just need the count
        fields: 'id,value',
      }),
      api.get<ApiListResponse<Obligation>>('/obligations', {
        collaboratorId,
        status: 'complete',
        number: 1,
        fields: 'id,value',
      }),
      api.get<ApiListResponse<Engagement>>('/engagements', {
        collaboratorId,
        number: 1,
        fields: 'id',
      }),
    ])

    // For totals, we'd need to fetch all or have a dedicated endpoint
    // For now, we just return counts which are available from total
    return {
      pendingRewardsTotal: 0, // Would need aggregation endpoint
      pendingRewardsCount: pendingRewards.total,
      completedRewardsTotal: 0, // Would need aggregation endpoint
      completedRewardsCount: completedRewards.total,
      engagementsCount: engagements.total,
      conversionsCount: completedRewards.total, // Approximation
    }
  },
}
