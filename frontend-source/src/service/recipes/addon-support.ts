import type { FulfillmentMethod } from '@core/types/autofulfiller'

/** The recipe add-on that pays a currency out as store credit. */
export const CREDIT_ADDON_KEY = 'creditAutofulfiller'

/** The fulfillment method that add-on assigns. */
const CREDIT_METHOD_ID = 'credit'

/**
 * Whether a recipe add-on can do its job here.
 *
 * The store-credit add-on is only worth offering where credit can be spent at
 * a checkout. The API marks the credit method unavailable where nothing can
 * redeem it (Siren Cloud with no such source), and the recipe apply then skips
 * the mapping. Hiding the add-on keeps the modal from promising it.
 *
 * Until the method list loads, or when it cannot be read, every add-on stays
 * offered, as it was before this check existed.
 *
 * @param methods The fulfillment methods from GET /autofulfillers/methods, or null when not known.
 */
export function isAddonSupported(key: string, methods: FulfillmentMethod[] | null): boolean {
  if (key !== CREDIT_ADDON_KEY || methods === null) return true

  const credit = methods.find((method) => method.id === CREDIT_METHOD_ID)

  return credit === undefined || credit.available
}
