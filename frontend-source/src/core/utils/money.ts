/**
 * Fixed payout conversion for incentive configs.
 *
 * The API stores and returns every amount as an integer, and the currency
 * says what one integer is worth: cents for USD, whole units for a points
 * currency. People type and read the shown amount. Convert at the edge of a
 * form or a label, through the currency's definition, and nowhere else.
 *
 * @see ./currency.ts for the conversion itself.
 */
import { toShownAmount, toStoredAmount } from './currency'
import type { CurrencyDefinition } from './currency'

/** Incentive config fields that hold a fixed payout as a stored amount. */
export const FIXED_PAYOUT_FIELDS = ['payoutPerTransaction', 'payoutPerProduct', 'payoutPerLead'] as const

export type FixedPayoutField = (typeof FIXED_PAYOUT_FIELDS)[number]

function convertPayoutFields<T extends object>(config: T, convert: (amount: number) => number): T {
  const out = { ...config } as Record<string, unknown>

  for (const key of FIXED_PAYOUT_FIELDS) {
    const value = out[key]
    if (value === null || value === undefined || value === '') continue

    const amount = Number(value)
    if (!Number.isFinite(amount)) continue

    out[key] = convert(amount)
  }

  return out as T
}

/**
 * Read the fixed payout fields of an incentive config as numbers. The API
 * returns them as text ("500"). The amounts stay stored amounts.
 */
export function incentiveConfigAsNumbers<T extends object>(config: T): T {
  return convertPayoutFields(config, (amount) => amount)
}

/**
 * Convert the fixed payout fields of an incentive config from the API's
 * stored amounts to the amounts a person reads, in the given currency. Other
 * fields, such as the percentage, pass through.
 */
export function incentiveConfigToShown<T extends object>(config: T, definition: CurrencyDefinition | undefined): T {
  return convertPayoutFields(config, (amount) => toShownAmount(amount, definition))
}

/**
 * Convert the fixed payout fields of an incentive config from the amounts a
 * person typed to the amounts the API stores, in the given currency.
 */
export function incentiveConfigToStored<T extends object>(config: T, definition: CurrencyDefinition | undefined): T {
  return convertPayoutFields(config, (amount) => toStoredAmount(amount, definition))
}

/**
 * Re-express the fixed payout fields of a config of stored amounts in another
 * currency, keeping what the person sees. Five in dollars (stored 500)
 * becomes five in points (stored 5).
 */
export function incentiveConfigToCurrency<T extends object>(
  config: T,
  from: CurrencyDefinition | undefined,
  to: CurrencyDefinition | undefined
): T {
  return convertPayoutFields(config, (amount) => toStoredAmount(toShownAmount(amount, from), to))
}
