/**
 * The one place an amount becomes text.
 *
 * Every amount the API returns is an integer in the currency's smallest unit.
 * A real currency (USD, EUR) goes through `Intl.NumberFormat`. A currency the
 * org defined itself is drawn with its own symbol, symbol position and
 * precision. Anything else falls back to the bare number beside its code.
 *
 * `formatMoney` never throws. A screen that formats an amount must not go
 * blank because an org named a currency "FZTWO".
 */

/** How an org-defined currency is drawn. */
export interface CurrencyDefinition {
  code: string
  name?: string
  symbol?: string
  symbolPosition?: 'before' | 'after'
  /**
   * `internal` currencies are ledger credits counted in whole units.
   * `monetary` currencies are counted in hundredths, as real money is.
   */
  type?: 'monetary' | 'internal'
  /** Digits after the decimal point. Overrides what `type` implies. */
  precision?: number
}

export type CurrencyDefinitions =
  | ReadonlyArray<CurrencyDefinition>
  | ReadonlyMap<string, CurrencyDefinition>
  | null
  | undefined

export interface FormatMoneyOptions {
  /** The org's own currencies. A match here wins over the ISO list. */
  definitions?: CurrencyDefinitions
  /** Shown when the amount is missing or is not a number. */
  fallback?: string
}

const DEFAULT_CODE = 'USD'
const LOCALE = 'en-US'

/**
 * Codes that mean "the default currency". `currency` is what transactions
 * recorded before the API tracked a real code.
 */
const DEFAULT_MARKERS = new Set(['', 'CURRENCY'])

let isoCodes: Set<string> | null = null

function loadIsoCodes(): Set<string> {
  if (isoCodes) return isoCodes

  try {
    const supported = (Intl as unknown as { supportedValuesOf?: (key: string) => string[] }).supportedValuesOf
    isoCodes = new Set(typeof supported === 'function' ? supported('currency') : [])
  } catch {
    isoCodes = new Set()
  }

  return isoCodes
}

/** Normalizes a code for lookup. Missing codes and the legacy marker mean the default currency. */
export function normalizeCurrencyCode(code: string | null | undefined): string {
  const upper = typeof code === 'string' ? code.trim().toUpperCase() : ''
  return DEFAULT_MARKERS.has(upper) ? DEFAULT_CODE : upper
}

/**
 * True for a real ISO 4217 code.
 *
 * `Intl.NumberFormat` accepts any three letters, so a three-letter custom
 * code such as "PTS" would pass a try-and-see check. The list of currencies
 * the runtime knows is the honest answer. An older runtime without that list
 * falls back to try-and-see.
 */
export function isIsoCurrency(code: string | null | undefined): boolean {
  const upper = normalizeCurrencyCode(code)
  if (!/^[A-Z]{3}$/.test(upper)) return false

  const known = loadIsoCodes()
  if (known.size > 0) return known.has(upper)

  try {
    new Intl.NumberFormat(LOCALE, { style: 'currency', currency: upper })
    return true
  } catch {
    return false
  }
}

/** Finds the org's definition for a code, if it has one. */
export function findCurrencyDefinition(
  code: string | null | undefined,
  definitions: CurrencyDefinitions
): CurrencyDefinition | undefined {
  if (!definitions) return undefined
  const upper = normalizeCurrencyCode(code)

  if (Array.isArray(definitions)) {
    return (definitions as ReadonlyArray<CurrencyDefinition>).find(
      (definition) => definition?.code?.toUpperCase() === upper
    )
  }

  const map = definitions as ReadonlyMap<string, CurrencyDefinition>
  return map.get(upper) ?? map.get(String(code ?? ''))
}

function clampPrecision(value: unknown, otherwise: number): number {
  const digits = Number(value)
  if (!Number.isInteger(digits) || digits < 0 || digits > 8) return otherwise
  return digits
}

/** Digits after the decimal point for an org-defined currency. */
export function customCurrencyPrecision(definition: CurrencyDefinition | undefined): number {
  if (!definition) return 0
  return clampPrecision(definition.precision, definition.type === 'monetary' ? 2 : 0)
}

function formatNumber(value: number, digits: number): string {
  try {
    return value.toLocaleString(LOCALE, { minimumFractionDigits: digits, maximumFractionDigits: digits })
  } catch {
    return value.toFixed(digits)
  }
}

function formatCustom(amount: number, code: string, definition: CurrencyDefinition | undefined): string {
  const digits = customCurrencyPrecision(definition)
  const text = formatNumber(amount / 10 ** digits, digits)
  const symbol = definition?.symbol?.trim() || code

  if (definition?.symbolPosition === 'before' && definition.symbol?.trim()) {
    // A minus sign reads better before the symbol: "-★5", not "★-5".
    return amount < 0 ? `-${symbol}${text.replace(/^-/, '')}` : `${symbol}${text}`
  }

  return `${text} ${symbol}`
}

/**
 * Formats an amount held in the currency's smallest unit.
 *
 * @param amount The amount from the API, for example 1050 for $10.50.
 * @param code The currency code. Missing means the default currency.
 * @param options The org's own currencies and the text for a missing amount.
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

    const upper = normalizeCurrencyCode(code)
    const definition = findCurrencyDefinition(upper, options.definitions)

    if (!definition && isIsoCurrency(upper)) {
      return new Intl.NumberFormat(LOCALE, { style: 'currency', currency: upper }).format(value / 100)
    }

    return formatCustom(value, upper, definition)
  } catch {
    try {
      return `${String(amount)} ${String(code ?? '')}`.trim() || fallback
    } catch {
      return fallback
    }
  }
}

/**
 * Formats an amount a person typed, in whole currency units (10.5 for $10.50).
 * Form totals use this before the amount has been converted for the API.
 */
export function formatMajorMoney(
  amount: number | string | null | undefined,
  code?: string | null,
  options: FormatMoneyOptions = {}
): string {
  const fallback = options.fallback ?? '—'
  if (amount === null || amount === undefined || amount === '') return fallback

  const value = Number(amount)
  if (!Number.isFinite(value)) return fallback

  const upper = normalizeCurrencyCode(code)
  const definition = findCurrencyDefinition(upper, options.definitions)
  const scale = !definition && isIsoCurrency(upper) ? 100 : 10 ** customCurrencyPrecision(definition)

  return formatMoney(Math.round(value * scale), upper, options)
}

/**
 * The symbol for a currency: "$" for USD, the org's own symbol for a custom
 * currency, and the code itself when nothing better is known.
 */
export function currencySymbol(code: string | null | undefined, definitions?: CurrencyDefinitions): string {
  const upper = normalizeCurrencyCode(code)

  try {
    const definition = findCurrencyDefinition(upper, definitions)
    if (definition) return definition.symbol?.trim() || upper
    if (!isIsoCurrency(upper)) return upper

    const parts = new Intl.NumberFormat(LOCALE, {
      style: 'currency',
      currency: upper,
      currencyDisplay: 'narrowSymbol',
    }).formatToParts(0)

    return parts.find((part) => part.type === 'currency')?.value || upper
  } catch {
    return upper
  }
}

/** The name to show for a currency: the org's own name for a custom one, otherwise the code. */
export function currencyName(code: string | null | undefined, definitions?: CurrencyDefinitions): string {
  const upper = normalizeCurrencyCode(code)
  return findCurrencyDefinition(upper, definitions)?.name?.trim() || upper
}

/**
 * A short amount for a chart axis: "$1.2K", "$950", or a bare "950" for a
 * currency with no symbol worth an axis label.
 */
export function formatCompactMoney(
  amount: number | null | undefined,
  code?: string | null,
  definitions?: CurrencyDefinitions
): string {
  try {
    const value = Number(amount)
    if (!Number.isFinite(value)) return '0'

    const hasCode = typeof code === 'string' && code.trim() !== ''
    const upper = normalizeCurrencyCode(code)
    const definition = hasCode ? findCurrencyDefinition(upper, definitions) : undefined
    const iso = !definition && isIsoCurrency(upper)
    const major = value / (iso ? 100 : 10 ** customCurrencyPrecision(definition))
    const text = Math.abs(major) >= 1000 ? `${(major / 1000).toFixed(1)}K` : major.toFixed(0)

    return hasCode && iso ? `${currencySymbol(upper)}${text}` : text
  } catch {
    return '0'
  }
}
