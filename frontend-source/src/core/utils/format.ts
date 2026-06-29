/**
 * Valid ISO 4217 currency codes commonly used.
 * This is a subset - Intl.NumberFormat supports many more.
 */
const VALID_CURRENCY_CODES = new Set([
  'USD', 'EUR', 'GBP', 'CAD', 'AUD', 'JPY', 'CNY', 'CHF', 'INR', 'MXN',
  'BRL', 'KRW', 'SGD', 'HKD', 'NOK', 'SEK', 'DKK', 'NZD', 'ZAR', 'RUB',
  'TRY', 'PLN', 'THB', 'IDR', 'MYR', 'PHP', 'CZK', 'ILS', 'CLP', 'PKR',
  'EGP', 'TWD', 'SAR', 'AED', 'COP', 'ARS', 'VND', 'HUF', 'UAH', 'NGN',
])

/**
 * Check if a string is a valid ISO 4217 currency code.
 * Uses a known list first, then falls back to testing with Intl.NumberFormat.
 */
export function isValidCurrencyCode(code: string | undefined | null): boolean {
  if (!code || typeof code !== 'string' || code.length !== 3) {
    return false
  }
  const upperCode = code.toUpperCase()
  if (VALID_CURRENCY_CODES.has(upperCode)) {
    return true
  }
  // Try to validate with Intl.NumberFormat as fallback
  try {
    new Intl.NumberFormat('en-US', { style: 'currency', currency: upperCode })
    return true
  } catch {
    return false
  }
}

/**
 * Format an amount as currency.
 *
 * @param amount - Amount in cents (will be divided by 100)
 * @param currencyCode - ISO 4217 currency code (e.g., 'USD', 'EUR')
 * @param fallback - Value to return if formatting fails (default: '—')
 * @returns Formatted currency string
 */
export function formatCurrency(
  amount: number | undefined | null,
  currencyCode: string | undefined | null,
  fallback = '—'
): string {
  if (amount === undefined || amount === null) {
    return fallback
  }

  const code = currencyCode?.toUpperCase() || 'USD'

  // Validate currency code before attempting format
  if (!isValidCurrencyCode(code)) {
    // Fallback to plain number format with code prefix
    try {
      const formatted = new Intl.NumberFormat('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      }).format(amount / 100)
      return `${code} ${formatted}`
    } catch {
      return fallback
    }
  }

  try {
    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency: code,
    }).format(amount / 100)
  } catch {
    return fallback
  }
}

/**
 * Get the currency symbol for a currency code.
 *
 * @param currencyCode - ISO 4217 currency code
 * @returns Currency symbol (e.g., '$', '€') or the code itself if not found
 */
export function getCurrencySymbol(currencyCode: string | undefined | null): string {
  const code = currencyCode?.toUpperCase() || 'USD'

  if (!isValidCurrencyCode(code)) {
    return code || '$'
  }

  try {
    const formatted = new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency: code,
      currencyDisplay: 'narrowSymbol',
    }).format(0)
    // Extract symbol from formatted string (e.g., "$0.00" -> "$")
    const symbol = formatted.replace(/[\d.,\s]/g, '').trim()
    return symbol || code
  } catch {
    return code || '$'
  }
}
