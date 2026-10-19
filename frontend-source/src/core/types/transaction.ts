/**
 * Every status the backend writes to a transaction. A sale is recorded as
 * `complete`. A refund event sets `cancelled`, and the bulk actions on the
 * transactions list set `cancelled` or `refunded`.
 */
export const TRANSACTION_STATUSES = ['pending', 'complete', 'failed', 'cancelled', 'refunded'] as const

/**
 * Transaction status values. `unknown` stands in for a status this build does
 * not know, so a new backend status is never shown as one of the others.
 */
export type TransactionStatus = (typeof TRANSACTION_STATUSES)[number] | 'unknown'

/**
 * A transaction represents a commerce event that may trigger conversions.
 * This is the source event for the affiliate pipeline.
 *
 * Note: The backend Transaction model is minimal (id, status, dateCreated).
 * Details are stored in separate TransactionDetail records.
 */
export interface Transaction {
  id: number
  status: TransactionStatus
  dateCreated: string
  dateModified?: string

  // Source tracking (e.g., WooCommerce order, EDD payment)
  source?: string       // e.g., 'woocommerce', 'edd', 'manual'
  sourceId?: string     // e.g., WooCommerce order ID

  // Extended fields - joined from TransactionDetail or computed
  details?: TransactionDetail[]
  totalValue?: number
  currency?: string
  conversionCount?: number

  // Computed totals (for receipt display)
  subtotal?: number
  taxTotal?: number
  shippingTotal?: number
  discountTotal?: number
  feeTotal?: number
}

/**
 * A transaction detail represents a line item within a transaction.
 */
export interface TransactionDetail {
  id: number
  transactionId: number
  name: string
  description?: string
  type: string
  value: number
  quantity: number
  units: string
}
