import { useCallback, useEffect } from 'react'
import { formatMoney, formatMajorMoney, currencySymbol, currencyName } from '@core/utils/currency'
import type { CurrencyDefinition } from '@core/utils/currency'
import { useCustomCurrenciesStore } from '@service/stores/custom-currencies'

export interface MoneyFormatter {
  /** Formats an amount from the API, held in the currency's smallest unit. */
  formatMoney: (amount: number | string | null | undefined, code?: string | null, fallback?: string) => string
  /** Formats an amount a person typed, in whole currency units. */
  formatMajorMoney: (amount: number | string | null | undefined, code?: string | null, fallback?: string) => string
  currencySymbol: (code?: string | null) => string
  currencyName: (code?: string | null) => string
  /** The org's own currencies, empty until they load. */
  definitions: ReadonlyArray<CurrencyDefinition>
}

/** The org's custom currencies, loading them the first time they are asked for. */
function useStoredCurrencyDefinitions(): ReadonlyArray<CurrencyDefinition> {
  const definitions = useCustomCurrenciesStore((state) => state.items) as ReadonlyArray<CurrencyDefinition>
  const ensureLoaded = useCustomCurrenciesStore((state) => state.ensureLoaded)

  useEffect(() => {
    ensureLoaded()
  }, [ensureLoaded])

  return definitions
}

const NO_CUSTOM_CURRENCIES: ReadonlyArray<CurrencyDefinition> = []

/** An edition without custom currencies has none to load. */
function useNoCurrencyDefinitions(): ReadonlyArray<CurrencyDefinition> {
  return NO_CUSTOM_CURRENCIES
}

// Custom currencies ship with Essentials and up. The build flag is a
// constant, so each build always calls the same hook.
const useCustomCurrencyDefinitions = import.meta.env.FEATURE_CUSTOM_CURRENCIES
  ? useStoredCurrencyDefinitions
  : useNoCurrencyDefinitions

/**
 * Formats amounts with the org's own currencies taken into account.
 *
 * The first screen to call this loads the org's custom currencies. Screens
 * re-render when the list arrives, so an amount in a custom currency is drawn
 * with its code first and with its own symbol a moment later.
 */
export function useMoneyFormatter(): MoneyFormatter {
  const definitions = useCustomCurrencyDefinitions()

  const format = useCallback<MoneyFormatter['formatMoney']>(
    (amount, code, fallback) => formatMoney(amount, code, { definitions, fallback }),
    [definitions]
  )
  const formatMajor = useCallback<MoneyFormatter['formatMajorMoney']>(
    (amount, code, fallback) => formatMajorMoney(amount, code, { definitions, fallback }),
    [definitions]
  )
  const symbol = useCallback((code?: string | null) => currencySymbol(code, definitions), [definitions])
  const name = useCallback((code?: string | null) => currencyName(code, definitions), [definitions])

  return { formatMoney: format, formatMajorMoney: formatMajor, currencySymbol: symbol, currencyName: name, definitions }
}
