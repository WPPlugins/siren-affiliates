import type { CouponIdentity, CouponStore } from '@service/api/coupons'

type Translate = (text: string) => string

/** What the merchant calls each store, by its id. */
export type StoreNames = Map<number, string>

export function storeNamesOf(stores: CouponStore[]): StoreNames {
  return new Map(stores.map((store) => [store.id, store.name]))
}

/**
 * A store copy's badge: "WooCommerce · Main store", "Shopify · every store",
 * or "Every store". A WordPress site is one store, so it names only the
 * integration.
 */
export function storeLabel(
  identity: Pick<CouponIdentity, 'propertyId' | 'integration' | 'integrationLabel'>,
  names: StoreNames,
  translate: Translate,
  singleStore: boolean
): string {
  const everyIntegration = identity.integration === ''
  const integration = everyIntegration ? translate('Every integration') : identity.integrationLabel

  if (singleStore) {
    return integration
  }

  if (identity.propertyId === 0) {
    return everyIntegration ? translate('Every store') : `${integration} · ${translate('every store')}`
  }

  const store = names.get(identity.propertyId) ?? `#${identity.propertyId}`

  return `${integration} · ${store}`
}

/** "Main store and Outlet", "Main store, Outlet and Shop": the stores a coupon works at, in words. */
export function storeList(identities: Pick<CouponIdentity, 'propertyId' | 'deleted'>[], names: StoreNames, translate: Translate): string {
  const seen = new Set<string>()

  for (const identity of identities) {
    if (identity.deleted) continue
    seen.add(identity.propertyId === 0 ? translate('every store') : names.get(identity.propertyId) ?? `#${identity.propertyId}`)
  }

  const list = [...seen]

  if (list.length <= 1) return list[0] ?? ''

  return `${list.slice(0, -1).join(', ')} ${translate('and')} ${list[list.length - 1]}`
}

/** The stores a coupon works at, counting each once. */
export function liveStoreCount(identities: Pick<CouponIdentity, 'propertyId' | 'deleted'>[]): number {
  return new Set(identities.filter((identity) => !identity.deleted).map((identity) => identity.propertyId)).size
}
