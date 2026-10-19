/**
 * Money unit conversion.
 *
 * The API stores and returns every money amount as an integer in minor units
 * (cents for USD). People type and read major units (dollars). Convert at the
 * edge of a form or a label, and nowhere else.
 */

/** Incentive config fields that hold a money amount in minor units. */
export const FIXED_PAYOUT_FIELDS = ['payoutPerTransaction', 'payoutPerProduct', 'payoutPerLead'] as const

/**
 * Convert a major-unit amount a person typed (10.5) to minor units (1050).
 * Rounds to the nearest minor unit, so 0.1 + 0.2 style float noise never
 * reaches the API.
 */
export function majorToMinor(amount: number): number {
  return Math.round(amount * 100)
}

/** Convert a minor-unit amount from the API (1050 or "1050") to major units (10.5). */
export function minorToMajor(amount: number | string): number {
  return Number(amount) / 100
}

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
 * Convert the fixed payout fields of an incentive config from the API's minor
 * units to the major units a form field or a flow diagram shows. Other fields,
 * such as the percentage, pass through.
 */
export function incentiveConfigToMajor<T extends object>(config: T): T {
  return convertPayoutFields(config, minorToMajor)
}

/**
 * Convert the fixed payout fields of an incentive config from the major units a
 * person typed to the minor units the API stores.
 */
export function incentiveConfigToMinor<T extends object>(config: T): T {
  return convertPayoutFields(config, majorToMinor)
}
