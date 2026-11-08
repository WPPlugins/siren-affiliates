/** What the sale API adds to a source to make a sale's source key. */
const ORDER_SUFFIX = /[_-]order$/

/**
 * A sale's source as a person reads it: the name the source registered, or
 * for a source that registered none, such as one a sale sent to the API named
 * for itself, its key in words. Registered names leave out the word "order",
 * so this does too: `verify_check_order` reads "Verify check".
 */
export function transactionSourceLabel(source: string, labels: Record<string, string> = {}): string {
  if (labels[source]) return labels[source]

  const words = source.replace(ORDER_SUFFIX, '').replace(/[_-]+/g, ' ').trim()

  return words ? words.charAt(0).toUpperCase() + words.slice(1) : source
}
