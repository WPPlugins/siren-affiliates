/**
 * Formats a credit balance for display.
 *
 * Credit balances are stored as whole credit units, not minor units. The unit
 * count is shown directly alongside the currency's symbol — e.g. 50 units of a
 * "$" store-credit currency renders "$50", and 50 units of a "★" points
 * currency renders "50 ★". The dollar value of those units (units divided by
 * the currency's exchangeRate) is a separate, checkout-time concern and is
 * intentionally not applied here, so the displayed balance matches what
 * CreditService stores and adjusts.
 *
 * @param amount Balance in whole credit units.
 * @param currency Currency display info.
 * @returns Formatted string, e.g. "$50" or "50 ★"
 */
export function formatCreditBalance(
  amount: number,
  currency: { symbol: string; symbolPosition: 'before' | 'after' }
): string {
  const value = amount.toLocaleString('en-US', {
    maximumFractionDigits: 0,
  })

  if (currency.symbolPosition === 'before') {
    return `${currency.symbol}${value}`
  }
  return `${value} ${currency.symbol}`
}

/**
 * Formats a currency for a picker option: "code — label", collapsing to just
 * the code when the label adds nothing (standard currencies come back with
 * label === code, which would otherwise read "USD - USD"). Custom currencies
 * keep their descriptive label, e.g. "GOLD - Gold Coins".
 */
export function formatCurrencyOptionLabel(currency: { code: string; label?: string }): string {
  const label = currency.label?.trim()
  if (!label || label === currency.code) {
    return currency.code
  }
  return `${currency.code} - ${label}`
}
