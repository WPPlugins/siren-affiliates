/**
 * Types for the collaborator dashboard app.
 *
 * The collaborator dashboard provides self-service features for affiliates/partners
 * including viewing their rewards, engagements, coupons, and profile.
 */

import type { Collaborator } from './collaborator'
import type { Engagement } from './engagement'
import type { Obligation } from './obligation'

/**
 * Base window.sirenConfig for all React admin screens.
 * Contains the minimum required fields for API configuration.
 */
export interface BaseSirenConfig {
  apiBase: string
  nonce: string
  logoutUrl?: string
  /** Active plugin tier. Defaults to 'lite' when absent. */
  tier?: 'lite' | 'essentials' | 'plus' | 'pro'
  /**
   * Coarse-grained flags describing which gated Siren surfaces the current
   * WordPress user is allowed to see. Shadows the PHP capability checks
   * done at asset-enqueue time so the UI can hide tabs and buttons the
   * user would otherwise 403 on. Server-side checks remain authoritative.
   */
  capabilities?: {
    utilities?: boolean
    recipeImport?: boolean
    recipeExport?: boolean
  }
}

/**
 * Extended window.sirenConfig for collaborator dashboard screens.
 * These additional fields are injected by EnqueueReactAdminAssets for collaborator screens.
 */
export interface CollaboratorSirenConfig extends BaseSirenConfig {
  collaboratorId: number
  urlReference: string // Query param name for referral links (e.g., "ref")
  baseUrl: string // Site URL for building referral links
  trackingId: string | null // The collaborator's referral code
  // Portal-specific fields (optional, only present in standalone portal)
  logoutUrl?: string // URL to logout and redirect
  collaboratorStatus?: string // Collaborator account status (e.g., "active", "inactive", "deleted")
  logoUrl?: string // Custom logo URL for portal sidebar branding
}

/**
 * Dashboard statistics summary for a collaborator.
 */
export interface CollaboratorStats {
  /** Total pending rewards (obligations) value */
  pendingRewardsTotal: number
  /** Number of pending rewards */
  pendingRewardsCount: number
  /** Total completed rewards value */
  completedRewardsTotal: number
  /** Number of completed rewards */
  completedRewardsCount: number
  /** Total engagements (clicks, referrals) */
  engagementsCount: number
  /** Number of conversions from engagements */
  conversionsCount: number
}

/**
 * Configuration for the referral URL generator.
 */
export interface ReferralConfig {
  /** The collaborator's tracking/referral code */
  trackingId: string
  /** The query parameter name to use (e.g., "ref") */
  urlReference: string
  /** The site's base URL */
  baseUrl: string
}

/**
 * A coupon code alias associated with a collaborator.
 */
export interface CollaboratorCoupon {
  id: number
  code: string
  type: string // 'coupon', 'tracking', etc.
  description?: string
  dateCreated?: string
}

/**
 * Extended collaborator with dashboard-specific fields.
 */
export interface CollaboratorProfile extends Collaborator {
  /** All alias codes (coupons, tracking IDs) */
  aliases?: CollaboratorCoupon[]
}

/**
 * Input for updating collaborator profile.
 * Limited fields that collaborators can edit themselves.
 */
export interface CollaboratorProfileInput {
  fullName?: string
  nickname?: string
  referralCode?: string
}

/**
 * Paginated list response matching API format.
 */
export interface CollaboratorDashboardListResponse<T> {
  items: T[]
  total: number
  page: number
  perPage: number
  totalPages: number
}

/**
 * Reward (obligation) display item for the dashboard.
 * Extends Obligation with display-friendly fields.
 */
export type CollaboratorReward = Obligation

/**
 * Engagement display item for the dashboard.
 */
export type CollaboratorEngagement = Engagement
