/**
 * Generic registry option returned by registry endpoints.
 */
export interface RegistryOption {
  id: string
  name: string
  description?: string
  supportedIncentives?: string[]
  /** True for an archived option, such as one of the org's own events. Editors offer it only where it's already in use. */
  archived?: boolean
  /**
   * On a distributor metric type: true when its trigger fires on a sale
   * (`SaleMetricTrigger`), so it can score a sale's value and take a program
   * limit. A registry that sends the key on no option has not said, and the
   * editor then offers what it offered before.
   */
  firesOnSale?: boolean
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
