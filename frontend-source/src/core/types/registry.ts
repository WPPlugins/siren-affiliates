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
 * Currency registry entry.
 */
export interface CurrencyOption {
  code: string
  label: string
  symbol?: string
}
