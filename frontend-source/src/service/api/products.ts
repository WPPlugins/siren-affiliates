import { api } from './client'

/**
 * Client for Siren's products (/products).
 *
 * A Siren product is Siren's own record of something stores sell. It may be
 * sold on several stores, each a listing with the store's own id, name and
 * SKU for it, and its owners earn on every one of them. Siren never merges
 * two products on its own. It suggests possible matches, and the merchant
 * decides.
 */

/** One store's listing of a product. */
export interface ProductListing {
  id: number
  /** The store's Property, or 0 on a WordPress install and for a listing from before Properties. */
  propertyId: number
  /** The integration's own id, such as `wc` or `shopify`. */
  integration: string
  /** The store's id for the product. */
  platformId: string | null
  /** What the store calls it. Empty until the store names it. */
  name: string
  sku: string
  /** The store deleted, trashed or archived it. */
  removed: boolean
  /** When a save, an import, a webhook or a sale last confirmed it. */
  lastSeenAt: string | null
  parentPlatformId?: string | null
}

export interface ProductOwnerRef {
  id: number
  name: string
}

export interface Product {
  id: number
  name: string
  mergedIntoId: number | null
  /** The Siren product this variation belongs to. */
  parentId?: number | null
  listings: ProductListing[]
  owners: ProductOwnerRef[]
  /** How many possible matches wait for the merchant. */
  openSuggestions: number
  dateCreated: string
  /** Set when the product asked for was merged into this one. */
  mergedFrom?: number
}

/** Whether an active integration provides products, from Siren's record capability service. */
export interface ProductCapability {
  /** An active integration on a store the member reaches provides products. */
  available: boolean
  /** Products the member reaches exist. */
  hasRecords: boolean
  /** The stores whose integrations provide products. */
  propertyIds: number[]
}

export interface ProductList {
  products: Product[]
  total: number
  page: number
  perPage: number
  maxOwners: number
  /** Null where Siren can't tell. */
  capability?: ProductCapability | null
}

/** A possible match: another product that may be the same thing. */
export interface ProductMatch {
  /** The suggestion's id, for "Not the same". */
  id: number
  /** What they share: the same SKU, or the same name, on different stores. */
  signal: 'same_sku' | 'same_name' | string
  strength: number
  product: Product
}

/** What happens to the owners when merged products have different ones. */
export type OwnerChoice = 'combine' | 'survivor'

/** A question a merge asks before it runs. */
export interface MergeQuestion {
  key: string
  options: string[]
  multiple: boolean
}

export interface MergePreview {
  conflicts: MergeQuestion[]
  /** The names the survivor may take. */
  names: string[]
}

export interface MergeRequest {
  survivorId: number
  productIds: number[]
  owners?: OwnerChoice
  name?: string
}

export interface ListProductsParams {
  search?: string
  propertyId?: number
  integration?: string
  ownerId?: number
  sold?: boolean
  hasMatches?: boolean
  page?: number
  perPage?: number
}

export interface NewProduct {
  propertyId: number
  integration: string
  platformId: string
  name: string
}

/** The most owners a product may have. */
export const MAX_PRODUCT_OWNERS = 10

export const productsApi = {
  list: (params: ListProductsParams = {}) =>
    api.get<ProductList>('/products', {
      search: params.search?.trim() || undefined,
      propertyId: params.propertyId,
      integration: params.integration || undefined,
      ownerId: params.ownerId,
      sold: params.sold ? 1 : undefined,
      hasMatches: params.hasMatches ? 1 : undefined,
      page: params.page ?? 1,
      perPage: params.perPage ?? 25,
    }),

  get: (id: number) => api.get<{ product: Product }>(`/products/${id}`).then((response) => response.product),

  rename: (id: number, name: string) =>
    api.patch<{ product: Product }>(`/products/${id}`, { name }).then((response) => response.product),

  setOwners: (id: number, owners: number[]) =>
    api.put<{ product: Product }>(`/products/${id}/owners`, { owners }).then((response) => response.product),

  add: (product: NewProduct) => api.post<{ product: Product }>('/products', product).then((response) => response.product),

  matches: (id: number) => api.get<{ matches: ProductMatch[] }>(`/products/${id}/matches`).then((response) => response.matches),

  dismissMatch: (id: number, matchId: number) =>
    api.post<{ matches: ProductMatch[] }>(`/products/${id}/matches/${matchId}/dismiss`, {}).then((response) => response.matches),

  previewMerge: (survivorId: number, productIds: number[]) =>
    api.post<MergePreview>('/products/merge/preview', { survivorId, productIds }),

  merge: (request: MergeRequest) => api.post<{ product: Product }>('/products/merge', request).then((response) => response.product),

  splitListing: (id: number, listingId: number) =>
    api.post<{ product: Product }>(`/products/${id}/listings/${listingId}/split`, {}).then((response) => response.product),
}

/** The most products one merge takes, survivor included. */
export const MAX_MERGE_PRODUCTS = 20

/** The live listings of a product: the stores that sell it now. */
export function liveListings(product: Pick<Product, 'listings'>): ProductListing[] {
  return product.listings.filter((listing) => !listing.removed)
}
