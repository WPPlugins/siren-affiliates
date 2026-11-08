/**
 * API module for the collaborator dashboard.
 *
 * This module wraps existing API endpoints for use in the collaborator dashboard,
 * automatically scoping requests to the current collaborator's data.
 */

import { api } from './client'
import { isAliasType } from '@service/lib/aliasTypes'
import type { ApiListResponse } from '@core/types/api'
import type { Collaborator } from '@core/types/collaborator'
import type { Engagement } from '@core/types/engagement'
import type { Obligation } from '@core/types/obligation'
import type { Payout } from '@core/types/fulfillment'
import type {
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
  'creditBalances',
  // How many customers credit them for life. A number only: the portal never
  // names or identifies a customer.
  'linkedCustomerCount',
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
  'payoutId',
  'programName',
  'conversionId',
  'conversionType',
  'conversionAmount',
  'dateCreated',
]

/**
 * Every obligation status a collaborator's money can be in, plus rejected so the
 * commissions table can show a reward that was turned down. The list is explicit
 * because the admin lists leave draft out by default.
 */
const REWARD_STATUSES = 'draft,approved,complete,rejected'

/** Rows fetched per request when reading a whole list. */
const FULL_LIST_PAGE_SIZE = 100

/**
 * Stop reading a list after this many requests. A collaborator past this many rows
 * needs server-side totals, and the portal says the figures are partial.
 */
const FULL_LIST_MAX_PAGES = 50

/** A whole list read page by page. */
export interface FullList<T> {
  items: T[]
  /** True when the list was longer than the portal is willing to read. */
  truncated: boolean
}

/**
 * Reads every page of a list endpoint.
 *
 * The portal adds the collaborator's money up itself, so a total over one page of
 * rows would be wrong. This keeps asking until the endpoint has no more rows.
 */
async function fetchFullList<T>(
  endpoint: string,
  params: Record<string, string | number | undefined>
): Promise<FullList<T>> {
  const items: T[] = []

  for (let page = 0; page < FULL_LIST_MAX_PAGES; page++) {
    const response = await api.get<ApiListResponse<T>>(endpoint, {
      ...params,
      offset: page * FULL_LIST_PAGE_SIZE,
      number: FULL_LIST_PAGE_SIZE,
    })

    items.push(...response.items)

    if (response.items.length < FULL_LIST_PAGE_SIZE || items.length >= response.total) {
      return { items, truncated: false }
    }
  }

  return { items, truncated: true }
}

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
   * @param input The fields to update (limited to what collaborators can edit).
   *              The request body carries exactly fullName, nickname and trackingId.
   */
  updateProfile: (collaboratorId: number, input: CollaboratorProfileInput) => {
    // The API reads a new referral code from `trackingId`. It returns the code as
    // `referralCode` but ignores that name on write, so sending the form's field
    // as-is reported a successful save and changed nothing.
    const { referralCode, ...rest } = input

    return api.put<Collaborator>(`/collaborators/${collaboratorId}`, {
      ...rest,
      ...(referralCode ? { trackingId: referralCode } : {}),
    })
  },

  /**
   * Get every reward (obligation) of the current collaborator, in every status that
   * matters to them. The backend also limits the list to the caller's own rows via
   * AutoFilterByOwnerMiddleware.
   *
   * @param collaboratorId The collaborator ID
   */
  getAllRewards: (collaboratorId: number): Promise<FullList<Obligation>> =>
    fetchFullList<Obligation>('/obligations', {
      collaboratorId,
      status: REWARD_STATUSES,
      orderBy: 'dateCreated',
      order: 'desc',
      fields: OBLIGATIONS_FIELDS.join(','),
    }),

  /**
   * Get every payout of the current collaborator.
   *
   * @param collaboratorId The collaborator ID
   */
  getAllPayouts: (collaboratorId: number): Promise<FullList<Payout>> =>
    fetchFullList<Payout>('/payouts', { collaboratorId, orderBy: 'dateCreated', order: 'desc' }),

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

    // Coupons only, a connected site's `coupon@property:N` included
    const aliases = (profile as { aliases?: CollaboratorCoupon[] }).aliases ?? []
    return aliases.filter((alias) => isAliasType(alias, 'coupon'))
  },
}
