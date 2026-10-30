/**
 * Generic registry option returned by registry endpoints.
 */
export interface RegistryOption {
  id: string
  name: string
  description?: string
  supportedIncentives?: string[]
}

/**
 * Standard response format for registry endpoints.
 */
export interface RegistryResponse {
  options: RegistryOption[]
}

/**
 * Currency registry entry: one currency and the definition its amounts are
 * converted and formatted with. The frontend holds no currency rules of its
 * own. See docs/architecture/currency-formatting.md.
 */
export interface CurrencyOption {
  code: string
  /** Same as code. Kept for older responses. */
  label: string
  /** The name a person reads, such as "US Dollar". */
  name?: string
  symbol?: string
  symbolPosition?: 'before' | 'after'
  /** Digits of a stored amount that sit after the decimal point. */
  scale: number
  /** Digits shown and typed. Never more than the scale. */
  decimalPlaces: number
  /** `monetary` is money. `internal` is a ledger unit such as points. */
  type?: 'monetary' | 'internal'
  /** True on the org's default currency. */
  isDefault?: boolean
}
