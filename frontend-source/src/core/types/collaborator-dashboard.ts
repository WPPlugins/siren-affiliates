import type { RecordCapabilities } from './store-records'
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
  /**
   * The signed-in person's collaborator status, on the standalone portal.
   * The portal sends it without a collaborator id for a person the role
   * policy refuses whose record is not active, so they read their status.
   */
  collaboratorStatus?: string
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
    /** Which kinds of store records the active extensions provide. */
    records?: RecordCapabilities
  }
  /**
   * Where this store runs Siren. Only the Siren Cloud connector injects it,
   * for users who manage Siren. A store Siren Cloud manages shows the
   * doorway admin.
   */
  connectedSite?: {
    connected: boolean
    forwarding: boolean
    /** The Siren Cloud dashboard, which "Go to dashboard" opens. */
    dashboardUrl: string
    /** True once the site cut over to Siren Cloud. It stays on Siren Cloud from then on. */
    cutOver?: boolean
    /** True when Siren Cloud refused the site's grant, after a disconnect here or by an admin there. */
    cloudDisconnected?: boolean
    /**
     * How much of the Siren admin the site shows. The Siren Cloud connector
     * shows only Connection settings ('connect-only') until it connects, and
     * the doorway after. Left out by a site that decides by forwarding alone.
     */
    adminScope?: 'full' | 'connect-only' | 'doorway'
  }
  /**
   * Where the Siren Cloud screen links: Siren Cloud's sign-in, which leads to
   * "Get the connector", and its sign-up page.
   */
  sirenCloud?: {
    signInUrl: string
    signUpUrl: string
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
 * Configuration for the referral URL generator.
 */
export interface ReferralConfig {
  /** The collaborator's tracking/referral code */
  trackingId: string
  /** The query parameter name to use (e.g., "ref") */
  urlReference: string
  /** The site's base URL */
  baseUrl: string
  /**
   * The organization sells only in person, at a storefront with no website.
   * A referral link has nowhere to point, so the dashboard offers the
   * collaborator's coupon code instead.
   */
  inPersonOnly?: boolean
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
