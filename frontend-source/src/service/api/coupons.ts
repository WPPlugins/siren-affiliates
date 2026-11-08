import { api } from '@service/api/client'

/**
 * Client for Siren's coupons, the records the Coupon codes screen lists.
 *
 * A Siren coupon is one code as Siren knows it. Each store it works at keeps
 * its own copy, with the store's spelling and the store's own id for it, so
 * SAVE20 at the main store and SAVE20 at the outlet can be one coupon that
 * credits one collaborator. Codes come from the stores. The merchant links
 * them to collaborators, merges copies that are the same coupon, and splits
 * a store off again.
 */

/** One store's copy of a coupon. */
export interface CouponIdentity {
  id: number
  /** The store. 0 means every store, or the one store of a WordPress site. */
  propertyId: number
  /** The integration, such as `wc` or `shopify`. Empty means every integration. */
  integration: string
  integrationLabel: string
  /** The code as the store spells it. */
  code: string
  /** The id a sale names the code by when it isn't the code, such as a Stripe promotion code's id. */
  bindingCode: string
  /** The store's own id for the coupon, or null for a code the store hasn't sent. */
  platformId: string | null
  /** The store removed the coupon. */
  deleted: boolean
}

export interface CouponHolder {
  id: number
  name: string
  status: string
}

/** Another coupon Siren thinks may be the same one. */
export interface CouponSuggestion {
  /** The suggestion's id, for "Not the same". */
  id: number
  couponId: number
  code: string
  signal: string
  strength: number
  /** Where the other coupon works. */
  stores: { propertyId: number; integration: string; integrationLabel: string }[]
}

export interface Coupon {
  id: number
  /** The name the merchant knows the coupon by. */
  code: string
  holderId: number | null
  holder: CouponHolder | null
  mergedIntoId: number | null
  /** Set for a store credit code, the currency its credit is in. */
  currency: string | null
  identities: CouponIdentity[]
  uses: { count: number; lastUsedAt: string | null }
  suggestions: CouponSuggestion[]
  dateCreated: string | null
  dateModified: string | null
}

export interface CouponList {
  items: Coupon[]
  total: number
  page: number
  perPage: number
}

export interface CouponQuery {
  propertyId?: number
  integration?: string
  search?: string
  /** True for linked coupons, false for coupons no one holds. */
  linked?: boolean
  holderId?: number
  kind?: 'attribution' | 'credit'
  includeRemoved?: boolean
  /** Only coupons with an open merge suggestion. */
  suggested?: boolean
  /** Only coupons used on this sale. */
  transactionId?: number
  page?: number
  perPage?: number
}

/**
 * A store a code can be added at, with the integrations on it that provide
 * coupons. `preview` marks one shown only for the integration preview.
 */
export interface CouponStore {
  id: number
  name: string
  integrations: { slug: string; label: string; preview?: boolean }[]
}

/** A question a merge needs answered, such as which collaborator to keep. */
export interface CouponMergeConflict {
  key: string
  options: Array<number | string>
  multiple: boolean
}

/** The longest code the server keeps. */
export const COUPON_CODE_MAX_LENGTH = 255

/** The Coupon codes screen's address. */
export const COUPON_CODES_PATH = '/coupon-codes'

export function couponCodesPathFor(propertyId: number): string {
  return `${COUPON_CODES_PATH}?property=${propertyId}`
}

export function listCoupons(query: CouponQuery = {}): Promise<CouponList> {
  const params: Record<string, string | number> = {}

  if (query.propertyId !== undefined) params.propertyId = query.propertyId
  if (query.integration) params.integration = query.integration
  if (query.search && query.search.trim() !== '') params.search = query.search.trim()
  if (query.linked !== undefined) params.linked = query.linked ? 'yes' : 'no'
  if (query.holderId !== undefined) params.holderId = query.holderId
  if (query.kind) params.kind = query.kind
  if (query.includeRemoved) params.includeRemoved = 'true'
  if (query.suggested) params.suggested = 'true'
  if (query.transactionId !== undefined) params.transactionId = query.transactionId
  if (query.page !== undefined) params.page = query.page
  if (query.perPage !== undefined) params.perPage = query.perPage

  return api.get<CouponList>('/coupons', params)
}

export function getCoupon(id: number): Promise<{ coupon: Coupon; mergedFrom: number | null }> {
  return api.get(`/coupons/${id}`)
}

/** Links the coupon to a collaborator, or unlinks it with null. */
export function linkCoupon(id: number, holderId: number | null): Promise<{ coupon: Coupon }> {
  return api.patch(`/coupons/${id}`, { holderId })
}

/** Renames the coupon. Each store keeps its own spelling. */
export function renameCoupon(id: number, code: string): Promise<{ coupon: Coupon }> {
  return api.patch(`/coupons/${id}`, { code })
}

/** Adds a code a store hasn't sent yet. */
export function addCoupon(input: { code: string; propertyId: number; integration: string; holderId?: number | null }): Promise<{ coupon: Coupon }> {
  return api.post('/coupons', input)
}

/** Removes a coupon no store sent and no shopper used. */
export function deleteCoupon(id: number): Promise<{ deleted: boolean }> {
  return api.delete(`/coupons/${id}`)
}

export async function listCouponStores(): Promise<CouponStore[]> {
  return (await api.get<{ data: CouponStore[] }>('/coupons/stores')).data
}

/**
 * Merges coupons into the one the merchant keeps. When they credit different
 * collaborators, `holderId` names the one to keep. Without it the server
 * answers 409 with the question, which {@link mergeConflictsOf} reads.
 */
export function mergeCoupons(survivorId: number, couponIds: number[], holderId?: number | null): Promise<{ coupon: Coupon; mergedIds: number[] }> {
  return api.post('/coupons/merge', { survivorId, couponIds, ...(holderId ? { holderId } : {}) })
}

/** Splits one store's copy off into its own coupon. */
export function splitCouponIdentity(couponId: number, identityId: number): Promise<{ coupon: Coupon; split: Coupon }> {
  return api.post(`/coupons/${couponId}/identities/${identityId}/split`)
}

/** Says two coupons aren't the same, for good. */
export function dismissCouponSuggestion(id: number): Promise<{ id: number; state: string }> {
  return api.post(`/coupons/suggestions/${id}/dismiss`)
}

/** The questions a refused merge asks, from the error the client threw, or none. */
export function mergeConflictsOf(error: unknown): CouponMergeConflict[] {
  const data = (error as { data?: unknown } | null)?.data
  const conflicts = (data as { conflicts?: unknown } | undefined)?.conflicts

  return Array.isArray(conflicts) ? (conflicts as CouponMergeConflict[]) : []
}

/** A coupon no store sent and no shopper used, which the merchant may remove. */
export function isRemovableCoupon(coupon: Coupon): boolean {
  return coupon.currency === null && coupon.uses.count === 0 && coupon.identities.every((identity) => identity.platformId === null)
}

/** The coupon was removed from every store it worked at. */
export function isRemovedEverywhere(coupon: Coupon): boolean {
  return coupon.identities.length > 0 && coupon.identities.every((identity) => identity.deleted)
}
