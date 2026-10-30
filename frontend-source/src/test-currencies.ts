/**
 * The currency registry the unit tests format amounts with.
 *
 * It mirrors what `GET /registries/currencies` returns: core currencies as the
 * backend registers them, and two currencies an org defined itself. Screens
 * read every currency rule from the registry, so a test that renders an
 * amount needs one. `primeCurrencyRegistry` runs before every test.
 */
import type { CurrencyOption } from '@core/types/registry'
import { useRegistryStore } from '@service/stores/registries'

export const TEST_CURRENCIES: CurrencyOption[] = [
  { code: 'USD', label: 'USD', name: 'US Dollar', symbol: '$', symbolPosition: 'before', scale: 2, decimalPlaces: 2, type: 'monetary', isDefault: true },
  { code: 'EUR', label: 'EUR', name: 'Euro', symbol: '€', symbolPosition: 'before', scale: 2, decimalPlaces: 2, type: 'monetary', isDefault: false },
  { code: 'GBP', label: 'GBP', name: 'British Pound', symbol: '£', symbolPosition: 'before', scale: 2, decimalPlaces: 2, type: 'monetary', isDefault: false },
  // Stored in hundredths like every real currency, shown as whole yen.
  { code: 'JPY', label: 'JPY', name: 'Japanese Yen', symbol: '¥', symbolPosition: 'before', scale: 2, decimalPlaces: 0, type: 'monetary', isDefault: false },
  // An org's points currency: one stored integer is one whole point.
  { code: 'FZTWO', label: 'FZTWO', name: 'Fizz Points', symbol: 'FZ', symbolPosition: 'after', scale: 0, decimalPlaces: 0, type: 'internal', isDefault: false },
  // An org's own money, with three decimal places.
  { code: 'DINAR', label: 'DINAR', name: 'Dinar', symbol: 'KD', symbolPosition: 'after', scale: 3, decimalPlaces: 3, type: 'monetary', isDefault: false },
]

/** Loads the registry store, as a finished fetch would. */
export function primeCurrencyRegistry(currencies: CurrencyOption[] = TEST_CURRENCIES): void {
  useRegistryStore.setState({ currencies, currenciesRequested: true })
}

/** Empties the registry store, as before the first fetch. */
export function clearCurrencyRegistry(): void {
  useRegistryStore.setState({ currencies: [], currenciesRequested: true })
}
