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
  sourcePropertyId?: number | null // Property whose connected store supplied the order

  // Extended fields - joined from TransactionDetail or computed
  details?: TransactionDetail[]
  totalValue?: number | null
  totalsByCurrency?: Record<string, number>
  currency?: string | null
  conversionCount?: number
  /** Whether an admin sent this sale as a test. */
  isTest?: boolean | null

  // Computed totals (for receipt display)
  subtotal?: number
  taxTotal?: number
  shippingTotal?: number
  discountTotal?: number
  feeTotal?: number

  // Refunds written on the transaction as refund lines. refundedValue is
  // positive, and null when the refunds are in more than one currency.
  refunds?: TransactionRefund[] | null
  refundedValue?: number | null
}

/**
 * One refund written on a transaction. Siren makes up an id when the
 * platform gave none, and refundIdFromPlatform is then false.
 */
export interface TransactionRefund {
  refundId?: string | null
  refundIdFromPlatform: boolean
  refundedAt?: string | null
  /** How the platform ended the order, when it said. */
  kind?: 'refund' | 'cancelled' | 'voided' | null
  amount: number
  currency: string
  lines: TransactionRefundLine[]
}

/**
 * One line a refund added. Its value is negative when money went back.
 */
export interface TransactionRefundLine {
  id: number
  refundOf?: number | null
  name: string
  value: number
  quantity: number
  currency: string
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
