import type { Property } from '@service/api/properties'
import type { Transaction } from '@core/types/transaction'

/**
 * Sources whose id is the number a customer sees on their order. A payment id,
 * such as Stripe's cs_ and pi_ ids, is not one. Nor is a Shopify or North
 * Commerce order's internal id, a single LifterLMS or LearnDash payment, a form
 * entry, or a test sale. Activity notes hold the same rule, in `RecordNames`.
 */
const ORDER_SOURCES = ['wc_order', 'edd_order', 'llms_order']

export function isOrderSource(source: string | null | undefined): boolean {
  return !!source && ORDER_SOURCES.includes(source)
}

/** The connected store's order editor, when Siren knows how to form it. */
export function orderAdminUrl(transaction: Transaction, properties: Property[]): string | null {
  if (transaction.source !== 'wc_order' || !transaction.sourceId || !transaction.sourcePropertyId) return null

  const siteUrl = properties.find((property) => property.id === transaction.sourcePropertyId)?.siteUrl.trim()
  if (!siteUrl) return null

  try {
    const url = new URL(siteUrl)
    // A stored address may carry any scheme, and javascript: runs when clicked.
    if (url.protocol !== 'http:' && url.protocol !== 'https:') return null
    url.pathname = `${url.pathname.replace(/\/$/, '')}/wp-admin/admin.php`
    url.search = new URLSearchParams({ page: 'wc-orders', action: 'edit', id: transaction.sourceId }).toString()
    return url.toString()
  } catch {
    return null
  }
}
