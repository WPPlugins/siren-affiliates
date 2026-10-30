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
