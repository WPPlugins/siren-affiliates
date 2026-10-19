import { TRANSACTION_STATUSES, type TransactionStatus } from '@core/types/transaction'

/** The statuses a person can filter the transactions list by. */
export const TRANSACTION_FILTER_STATUSES = TRANSACTION_STATUSES

export const transactionStatusColors: Record<TransactionStatus, string> = {
  pending: 'status-badge status-yellow',
  complete: 'status-badge status-green',
  failed: 'status-badge status-red',
  cancelled: 'status-badge status-gray',
  refunded: 'status-badge status-blue',
  unknown: 'status-badge status-gray',
}

/** English labels. Screens pass each one through translate(). */
export const transactionStatusLabels: Record<TransactionStatus, string> = {
  pending: 'Pending',
  complete: 'Complete',
  failed: 'Failed',
  cancelled: 'Cancelled',
  refunded: 'Refunded',
  unknown: 'Unknown',
}
