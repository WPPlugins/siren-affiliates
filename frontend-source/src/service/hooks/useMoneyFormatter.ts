import { useCallback, useEffect } from 'react'
import {
  formatMoney,
  formatShownMoney,
  formatCompactMoney,
  currencySymbol,
  currencyName,
  resolveCurrencyDefinition,
} from '@core/utils/currency'
import type { CurrencyDefinition } from '@core/utils/currency'
import { useRegistryStore } from '@service/stores/registries'

export interface MoneyFormatter {
  /** Formats a stored amount from the API through its currency's definition. */
  formatMoney: (amount: number | string | null | undefined, code?: string | null, fallback?: string) => string
  /** Formats an amount a person typed, in the units they typed it. */
  formatShownMoney: (amount: number | string | null | undefined, code?: string | null, fallback?: string) => string
  /** A short amount for a chart axis. */
  formatCompactMoney: (amount: number | null | undefined, code?: string | null) => string
  currencySymbol: (code?: string | null) => string
  currencyName: (code?: string | null) => string
  /**
   * The definition for a code: its own when registered, the default
   * currency's when the code is missing. Undefined until the registry loads.
   */
  definitionFor: (code?: string | null) => CurrencyDefinition | undefined
  /** The currency registry, empty until it loads. */
  definitions: ReadonlyArray<CurrencyDefinition>
  /** True once the registry has loaded and amounts can be formatted. */
  ready: boolean
}

/**
 * Formats amounts with the definitions in the API's currency registry.
 *
 * The first screen to call this loads the registry. It is the same list for
 * the admin and for the collaborator portal, so the two always agree. Until
 * it arrives an amount shows the placeholder dash, because nothing here
 * guesses how a currency is stored.
 */
export function useMoneyFormatter(): MoneyFormatter {
  const definitions = useRegistryStore((state) => state.currencies) as ReadonlyArray<CurrencyDefinition>
  const ensureCurrencies = useRegistryStore((state) => state.ensureCurrencies)

  useEffect(() => {
    ensureCurrencies()
  }, [ensureCurrencies])

  const format = useCallback<MoneyFormatter['formatMoney']>(
    (amount, code, fallback) => formatMoney(amount, code, { definitions, fallback }),
    [definitions]
  )

  const formatShown = useCallback<MoneyFormatter['formatShownMoney']>(
    (amount, code, fallback) => formatShownMoney(amount, code, { definitions, fallback }),
    [definitions]
  )

  const compact = useCallback<MoneyFormatter['formatCompactMoney']>(
    (amount, code) => formatCompactMoney(amount, code, definitions),
    [definitions]
  )

  const symbol = useCallback((code?: string | null) => currencySymbol(code, definitions), [definitions])
  const name = useCallback((code?: string | null) => currencyName(code, definitions), [definitions])
  const definitionFor = useCallback(
    (code?: string | null) => resolveCurrencyDefinition(code, definitions),
    [definitions]
  )

  return {
    formatMoney: format,
    formatShownMoney: formatShown,
    formatCompactMoney: compact,
    currencySymbol: symbol,
    currencyName: name,
    definitionFor,
    definitions,
    ready: definitions.length > 0,
  }
}
