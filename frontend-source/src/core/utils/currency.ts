/**
 * The one place an amount becomes text, and the one place a typed amount
 * becomes the integer the API stores.
 *
 * This file holds no currency rules of its own. Every rule comes from a
 * currency definition, and every definition comes from the API's currency
 * registry (`GET /registries/currencies`). A currency says how many digits of
 * a stored amount sit after the decimal point (its scale), how many digits a
 * person sees and types (its decimal places), and where its symbol goes.
 *
 * - USD has scale 2. A stored 500 is $5.00.
 * - A points currency has scale 0. A stored 500 is 500 points.
 * - JPY has scale 2 and no decimal places. A stored 500 is ¥5.
 *
 * `formatMoney` never throws. A screen that formats an amount must not go
 * blank because an org named a currency "FZTWO".
 *
 * The backend twin is `Siren\Commerce\Services\CurrencyAmountService`.
 * See docs/architecture/currency-formatting.md.
 */

/** How a currency's amounts are stored and drawn. One registry entry. */
export interface CurrencyDefinition {
  code: string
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
  /** True on the org's default currency, which amounts with no code are read in. */
  isDefault?: boolean
}

export type CurrencyDefinitions =
  | ReadonlyArray<CurrencyDefinition>
  | ReadonlyMap<string, CurrencyDefinition>
  | null
  | undefined

export interface FormatMoneyOptions {
  /** The currency registry. Without it there is nothing to format with. */
  definitions?: CurrencyDefinitions
  /** Shown when the amount is missing, is not a number, or the registry has not loaded. */
  fallback?: string
}

const LOCALE = 'en-US'

/**
 * Codes that mean "the default currency". `currency` is what transactions
 * recorded before the API tracked a real code.
 */
const UNSET_MARKERS = new Set(['', 'CURRENCY'])

/** Trims and uppercases a code for lookup. */
export function normalizeCurrencyCode(code: string | null | undefined): string {
  return typeof code === 'string' ? code.trim().toUpperCase() : ''
}

/** True when a row carries no real currency code. */
export function isUnsetCurrencyCode(code: string | null | undefined): boolean {
  return UNSET_MARKERS.has(normalizeCurrencyCode(code))
}

function toList(definitions: CurrencyDefinitions): ReadonlyArray<CurrencyDefinition> {
  if (!definitions) return []
  if (Array.isArray(definitions)) return definitions as ReadonlyArray<CurrencyDefinition>
  return Array.from((definitions as ReadonlyMap<string, CurrencyDefinition>).values())
}

/** True once the registry has been loaded. An empty registry cannot format anything. */
export function hasCurrencyDefinitions(definitions: CurrencyDefinitions): boolean {
  return toList(definitions).length > 0
}

/** Finds the registered definition for a code. Undefined when it is not registered. */
export function findCurrencyDefinition(
  code: string | null | undefined,
  definitions: CurrencyDefinitions
): CurrencyDefinition | undefined {
  const upper = normalizeCurrencyCode(code)
  if (upper === '') return undefined

  return toList(definitions).find((definition) => definition?.code?.toUpperCase() === upper)
}

/**
 * The definition for a code nobody registered, such as a currency an org has
 * since deleted. It shows the code after the number and reads the amount in
 * hundredths, which is how every writer stored an unregistered code. The
 * backend makes the same choice in `CurrencyProviderService::resolveCurrency()`.
 */
export function unregisteredCurrency(code: string): CurrencyDefinition {
  return { code, name: code, symbol: code, symbolPosition: 'after', scale: 2, decimalPlaces: 2 }
}

/**
 * The definition to read an amount with.
 *
 * A registered code returns its definition. A missing code returns the org's
 * default currency. Any other code returns the unregistered fallback.
 * Undefined means the registry has not loaded yet, so nothing can be said.
 */
export function resolveCurrencyDefinition(
  code: string | null | undefined,
  definitions: CurrencyDefinitions
): CurrencyDefinition | undefined {
  const list = toList(definitions)
  if (list.length === 0) return undefined

  if (isUnsetCurrencyCode(code)) {
    return list.find((definition) => definition.isDefault) ?? list[0]
  }

  return findCurrencyDefinition(code, list) ?? unregisteredCurrency(normalizeCurrencyCode(code))
}

function digits(value: unknown, otherwise: number): number {
  const count = Number(value)
  if (!Number.isInteger(count) || count < 0 || count > 8) return otherwise
  return count
}

/** Digits of a stored amount after the decimal point. */
export function currencyScale(definition: CurrencyDefinition | undefined): number {
  return digits(definition?.scale, 2)
}

/** Digits a person sees and types. Never more than the scale. */
export function currencyDecimalPlaces(definition: CurrencyDefinition | undefined): number {
  const scale = currencyScale(definition)
  return Math.min(scale, digits(definition?.decimalPlaces, scale))
}

/**
 * Converts an amount a person typed (10.5) to the integer the API stores
 * (1050 for USD, 11 for points). Rounds to the nearest stored unit.
 *
 * The shift is done on the decimal text, so 19.99 is 1999 and never the 1998
 * that `19.99 * 100` gives.
 */
export function toStoredAmount(shown: number | string, definition: CurrencyDefinition | undefined): number {
  const value = Number(shown)
  if (!Number.isFinite(value)) return 0

  const shifted = Number(`${value}e${currencyScale(definition)}`)
  if (!Number.isFinite(shifted)) return Math.round(value * 10 ** currencyScale(definition))

  // Round half away from zero, as the backend does.
  return shifted < 0 ? -Math.round(-shifted) : Math.round(shifted)
}

/** Converts a stored amount from the API (1050) to the number a person reads (10.5 for USD). */
export function toShownAmount(stored: number | string, definition: CurrencyDefinition | undefined): number {
  const value = Number(stored)
  if (!Number.isFinite(value)) return 0

  const shifted = Number(`${value}e-${currencyScale(definition)}`)
  return Number.isFinite(shifted) ? shifted : value / 10 ** currencyScale(definition)
}

/** The step for a number input in this currency: "1" for points, "0.01" for dollars. */
export function amountInputStep(definition: CurrencyDefinition | undefined): string {
  const places = currencyDecimalPlaces(definition)
  return places === 0 ? '1' : (1 / 10 ** places).toFixed(places)
}

function formatNumber(value: number, places: number): string {
  try {
    return value.toLocaleString(LOCALE, { minimumFractionDigits: places, maximumFractionDigits: places })
  } catch {
    return value.toFixed(places)
  }
}

/**
 * Draws a stored amount with a definition: "$5.00", "¥5" or "500 FZ".
 *
 * A symbol placed before the number touches it. A symbol placed after is set
 * off by a space. A currency without a symbol shows its code after the number.
 */
export function formatWithDefinition(stored: number, definition: CurrencyDefinition): string {
  const text = formatNumber(Math.abs(toShownAmount(stored, definition)), currencyDecimalPlaces(definition))
  // A minus sign reads better before the symbol: "-$5.00", not "$-5.00".
  const sign = stored < 0 ? '-' : ''
  const symbol = definition.symbol?.trim() ?? ''

  if (symbol !== '' && definition.symbolPosition !== 'after') {
    return `${sign}${symbol}${text}`
  }

  return `${sign}${text} ${symbol !== '' ? symbol : definition.code}`
}

/**
 * Formats a stored amount from the API.
 *
 * @param amount The stored amount, for example 1050 for $10.50 or 500 for 500 points.
 * @param code The currency code. Missing means the org's default currency.
 * @param options The currency registry and the text for a missing amount.
 */
export function formatMoney(
  amount: number | string | null | undefined,
  code?: string | null,
  options: FormatMoneyOptions = {}
): string {
  const fallback = options.fallback ?? '—'

  try {
    if (amount === null || amount === undefined || amount === '') return fallback

    const value = Number(amount)
    if (!Number.isFinite(value)) return fallback

    const definition = resolveCurrencyDefinition(code, options.definitions)
    if (!definition) return fallback

    return formatWithDefinition(value, definition)
  } catch {
    return fallback
  }
}

/**
 * Formats an amount a person typed, in the units they typed it (10.5 for
 * $10.50, 5 for 5 points). Form totals use this before the amount has been
 * converted for the API.
 */
export function formatShownMoney(
  amount: number | string | null | undefined,
  code?: string | null,
  options: FormatMoneyOptions = {}
): string {
  const fallback = options.fallback ?? '—'
  if (amount === null || amount === undefined || amount === '') return fallback

  const value = Number(amount)
  if (!Number.isFinite(value)) return fallback

  const definition = resolveCurrencyDefinition(code, options.definitions)
  if (!definition) return fallback

  return formatWithDefinition(toStoredAmount(value, definition), definition)
}

/**
 * The symbol for a currency: "$" for USD, the org's own symbol for a custom
 * currency, and the code itself when the currency has no symbol or is not
 * registered.
 */
export function currencySymbol(code: string | null | undefined, definitions?: CurrencyDefinitions): string {
  const definition = resolveCurrencyDefinition(code, definitions)
  if (!definition) return normalizeCurrencyCode(code)

  return definition.symbol?.trim() || definition.code
}

/** The name to show for a currency: its registered name, otherwise its code. */
export function currencyName(code: string | null | undefined, definitions?: CurrencyDefinitions): string {
  const definition = resolveCurrencyDefinition(code, definitions)
  if (!definition) return normalizeCurrencyCode(code)

  return definition.name?.trim() || definition.code
}

/**
 * A short amount for a chart axis: "$1.2K", "$950" or "1.5K FZ".
 */
export function formatCompactMoney(
  amount: number | null | undefined,
  code?: string | null,
  definitions?: CurrencyDefinitions
): string {
  try {
    const value = Number(amount)
    if (!Number.isFinite(value)) return '0'

    const definition = resolveCurrencyDefinition(code, definitions)
    if (!definition) return '0'

    const shown = toShownAmount(value, definition)
    const text = Math.abs(shown) >= 1000 ? `${(shown / 1000).toFixed(1)}K` : shown.toFixed(0)
    const symbol = definition.symbol?.trim() ?? ''

    if (symbol === '') return text

    return definition.symbolPosition === 'after' ? `${text} ${symbol}` : `${symbol}${text}`
  } catch {
    return '0'
  }
}
